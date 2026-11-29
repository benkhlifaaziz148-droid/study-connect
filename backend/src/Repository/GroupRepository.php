<?php

namespace App\Repository;

use App\Entity\Etudiant;
use App\Entity\Group;
use App\Entity\Membership;
use App\Enum\Filiere;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Group>
 */
class GroupRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Group::class);
    }

    /**
     * Multi-criteria search (filière, keyword, status, "my groups") with pagination.
     *
     *  - filière X → groups for X + "toutes filières" groups
     *  - keyword   → name, description or tags (case-insensitive)
     *  - statut    → "ouvert" (members < quota) or "complet" (members >= quota), computed in SQL
     *
     * @return array{items: Group[], total: int}
     */
    public function search(
        ?Filiere $filiere = null,
        string $keyword = '',
        ?string $statut = null,
        ?Etudiant $memberOf = null,
        ?Etudiant $notMemberOf = null,
        int $page = 1,
        int $limit = 12,
    ): array {
        $qb = $this->createQueryBuilder('g')
            ->select('g.id')
            ->leftJoin('g.memberships', 'm')
            ->groupBy('g.id')
            ->orderBy('g.createdAt', 'DESC')
            ->addOrderBy('g.id', 'DESC');

        if ($filiere !== null) {
            $qb->andWhere('g.filiere = :filiere OR g.filiere IS NULL')->setParameter('filiere', $filiere);
        }

        $keyword = mb_strtolower(trim($keyword));
        if ($keyword !== '') {
            $qb->andWhere('LOWER(g.nom) LIKE :kw OR LOWER(g.description) LIKE :kw OR LOWER(g.tags) LIKE :kw')
                ->setParameter('kw', '%' . addcslashes($keyword, '%_\\') . '%');
        }

        if ($statut === 'ouvert') {
            $qb->having('COUNT(m.id) < MAX(g.quota)'); // MAX(quota) = the group's quota (grouped by group)
        } elseif ($statut === 'complet') {
            $qb->having('COUNT(m.id) >= MAX(g.quota)');
        }

        if ($memberOf !== null) {
            $qb->andWhere(sprintf('EXISTS (SELECT mm1.id FROM %s mm1 WHERE mm1.groupe = g AND mm1.etudiant = :memberOf)', Membership::class))
                ->setParameter('memberOf', $memberOf);
        }
        if ($notMemberOf !== null) {
            $qb->andWhere(sprintf('NOT EXISTS (SELECT mm2.id FROM %s mm2 WHERE mm2.groupe = g AND mm2.etudiant = :notMemberOf)', Membership::class))
                ->setParameter('notMemberOf', $notMemberOf);
        }

        // 1) ids of every matching group (cheap), 2) load only the requested page.
        $ids = array_map('intval', array_column($qb->getQuery()->getScalarResult(), 'id'));
        $total = count($ids);
        $pageIds = array_slice($ids, ($page - 1) * $limit, $limit);

        if ($pageIds === []) {
            return ['items' => [], 'total' => $total];
        }

        $groups = $this->findBy(['id' => $pageIds]);
        $byId = [];
        foreach ($groups as $group) {
            $byId[$group->getId()] = $group;
        }

        return ['items' => array_values(array_filter(array_map(fn (int $id) => $byId[$id] ?? null, $pageIds))), 'total' => $total];
    }
}
