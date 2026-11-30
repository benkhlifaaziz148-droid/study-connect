<?php

namespace App\Repository;

use App\Entity\Group;
use App\Entity\Message;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Message>
 */
class MessageRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Message::class);
    }

    /**
     * One page of history, returned oldest → newest (display order).
     *  - $before: messages older than this id (scrolling up, "infinite scroll")
     *  - $after:  messages newer than this id (catching up after a lost connection)
     * Cursor pagination on the id: stable even while new messages arrive.
     *
     * @return Message[]
     */
    public function findPage(Group $groupe, ?int $before = null, ?int $after = null, int $limit = 30): array
    {
        $qb = $this->createQueryBuilder('m')
            ->addSelect('a')
            ->leftJoin('m.auteur', 'a')
            ->where('m.groupe = :g')
            ->setParameter('g', $groupe)
            ->setMaxResults($limit);

        if ($after !== null) {
            // Oldest first so nothing is skipped if more than $limit arrived.
            $qb->andWhere('m.id > :after')->setParameter('after', $after)->orderBy('m.id', 'ASC');

            return $qb->getQuery()->getResult();
        }

        if ($before !== null) {
            $qb->andWhere('m.id < :before')->setParameter('before', $before);
        }
        $qb->orderBy('m.id', 'DESC');

        return array_reverse($qb->getQuery()->getResult());
    }

    /**
     * Latest message of each given group, in one query (for the "Messages" inbox).
     *
     * @param int[] $groupIds
     * @return array<int, Message> indexed by group id
     */
    public function findLatestByGroup(array $groupIds): array
    {
        if ($groupIds === []) {
            return [];
        }

        $latestIds = $this->createQueryBuilder('m2')
            ->select('MAX(m2.id)')
            ->where('m2.groupe IN (:ids)')
            ->groupBy('m2.groupe')
            ->getDQL();

        $messages = $this->createQueryBuilder('m')
            ->addSelect('a')
            ->leftJoin('m.auteur', 'a')
            ->where("m.id IN ($latestIds)")
            ->setParameter('ids', $groupIds)
            ->getQuery()
            ->getResult();

        $byGroup = [];
        foreach ($messages as $m) {
            $byGroup[$m->getGroupe()->getId()] = $m;
        }

        return $byGroup;
    }

    public function hasOlderThan(Group $groupe, int $id): bool
    {
        return (bool) $this->createQueryBuilder('m')
            ->select('1')
            ->where('m.groupe = :g AND m.id < :id')
            ->setParameter('g', $groupe)
            ->setParameter('id', $id)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
