<?php

namespace App\Repository;

use App\Entity\Etudiant;
use App\Entity\Evenement;
use App\Entity\Participation;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Evenement>
 */
class EvenementRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Evenement::class);
    }

    /**
     * Events a student may see: public events + events of their groups.
     *  - no range     → events not finished yet, soonest first
     *  - du/au range  → events overlapping [du, au[ (calendar month view)
     *  - $groupe      → int: one of my groups, 'public': public events only
     *  - $mine        → only the events I take part in
     *
     * @param int[] $myGroupIds
     *
     * @return Evenement[]
     */
    public function visibleFor(
        Etudiant $me,
        array $myGroupIds,
        ?\DateTimeImmutable $du = null,
        ?\DateTimeImmutable $au = null,
        int|string|null $groupe = null,
        bool $mine = false,
        int $limit = 50,
    ): array {
        $qb = $this->createQueryBuilder('e')
            ->leftJoin('e.groupe', 'g')->addSelect('g')
            ->leftJoin('e.createur', 'c')->addSelect('c');

        if ($groupe === 'public') {
            $qb->andWhere('e.groupe IS NULL');
        } elseif (\is_int($groupe)) {
            // A group I'm not in gives nothing (never someone else's events).
            $qb->andWhere('IDENTITY(e.groupe) IN (:groups)')
                ->setParameter('groups', \in_array($groupe, $myGroupIds, true) ? [$groupe] : [0]);
        } else {
            $qb->andWhere('e.groupe IS NULL OR IDENTITY(e.groupe) IN (:groups)')
                ->setParameter('groups', $myGroupIds ?: [0]);
        }

        if ($du !== null && $au !== null) {
            $qb->andWhere('e.debut < :au AND e.fin > :du')
                ->setParameter('du', $du->setTimezone(new \DateTimeZone('UTC')))
                ->setParameter('au', $au->setTimezone(new \DateTimeZone('UTC')));
        } else {
            $qb->andWhere('e.fin > :now')->setParameter('now', new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
        }

        if ($mine) {
            $qb->andWhere(\sprintf('EXISTS (SELECT 1 FROM %s p WHERE p.evenement = e AND p.etudiant = :me)', Participation::class))
                ->setParameter('me', $me);
        }

        return $qb->orderBy('e.debut', 'ASC')->addOrderBy('e.id', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * Global search: upcoming events I may see whose title, description or place match every word.
     *
     * @param int[] $myGroupIds
     *
     * @return array{items: Evenement[], total: int}
     */
    public function searchVisible(array $myGroupIds, string $query, int $limit = 5): array
    {
        $qb = $this->createQueryBuilder('e')
            ->leftJoin('e.groupe', 'g')->addSelect('g')
            ->where('e.groupe IS NULL OR IDENTITY(e.groupe) IN (:groups)')->setParameter('groups', $myGroupIds ?: [0])
            ->andWhere('e.fin > :now')->setParameter('now', new \DateTimeImmutable('now', new \DateTimeZone('UTC')))
            ->orderBy('e.debut', 'ASC');

        foreach (EtudiantRepository::words($query) as $i => $word) {
            $qb->andWhere("LOWER(e.titre) LIKE :w$i OR LOWER(e.description) LIKE :w$i OR LOWER(e.lieu) LIKE :w$i")
                ->setParameter("w$i", '%' . addcslashes($word, '%_\\') . '%');
        }

        $total = (int) (clone $qb)->select('COUNT(e.id)')->resetDQLPart('orderBy')->getQuery()->getSingleScalarResult();

        return ['items' => $qb->setMaxResults($limit)->getQuery()->getResult(), 'total' => $total];
    }

    /**
     * Upcoming events of a group (to clean up Google Agenda before the group is deleted).
     *
     * @return Evenement[]
     */
    public function upcomingOfGroup(int $groupId): array
    {
        return $this->createQueryBuilder('e')
            ->where('IDENTITY(e.groupe) = :g')->setParameter('g', $groupId)
            ->andWhere('e.fin > :now')->setParameter('now', new \DateTimeImmutable('now', new \DateTimeZone('UTC')))
            ->getQuery()
            ->getResult();
    }
}
