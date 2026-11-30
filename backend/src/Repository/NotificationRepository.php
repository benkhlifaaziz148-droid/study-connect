<?php

namespace App\Repository;

use App\Entity\Etudiant;
use App\Entity\Notification;
use App\Enum\TypeNotification;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Notification>
 */
class NotificationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Notification::class);
    }

    /** @return array{items: Notification[], total: int} newest activity first */
    public function pageFor(Etudiant $me, bool $unreadOnly, int $page, int $limit): array
    {
        $qb = $this->createQueryBuilder('n')
            ->leftJoin('n.acteur', 'a')->addSelect('a')
            ->where('n.destinataire = :me')->setParameter('me', $me)
            ->orderBy('n.createdAt', 'DESC')->addOrderBy('n.id', 'DESC')
            ->setFirstResult(($page - 1) * $limit)
            ->setMaxResults($limit);
        if ($unreadOnly) {
            $qb->andWhere('n.lueLe IS NULL');
        }
        $paginator = new Paginator($qb, fetchJoinCollection: false);

        return ['items' => iterator_to_array($paginator), 'total' => \count($paginator)];
    }

    public function countUnread(Etudiant $me): int
    {
        return (int) $this->createQueryBuilder('n')
            ->select('COUNT(n.id)')
            ->where('n.destinataire = :me')->setParameter('me', $me)
            ->andWhere('n.lueLe IS NULL')
            ->getQuery()
            ->getSingleScalarResult();
    }

    /** The unread notification with this key (to group the next occurrence into it). */
    public function findUnreadByKey(Etudiant $destinataire, TypeNotification $type, string $cle): ?Notification
    {
        return $this->findOneBy(['destinataire' => $destinataire, 'type' => $type, 'cle' => $cle, 'lueLe' => null]);
    }

    public function exists(Etudiant $destinataire, TypeNotification $type, string $cle): bool
    {
        return $this->count(['destinataire' => $destinataire, 'type' => $type, 'cle' => $cle]) > 0;
    }

    /** Marks as read (all, or only those with this key). Returns the number of notifications changed. */
    public function markRead(Etudiant $me, ?string $cle = null): int
    {
        $qb = $this->createQueryBuilder('n')
            ->update()
            ->set('n.lueLe', ':now')->setParameter('now', new \DateTimeImmutable())
            ->where('n.destinataire = :me')->setParameter('me', $me)
            ->andWhere('n.lueLe IS NULL');
        if ($cle !== null) {
            $qb->andWhere('n.cle = :cle')->setParameter('cle', $cle);
        }

        return $qb->getQuery()->execute();
    }
}
