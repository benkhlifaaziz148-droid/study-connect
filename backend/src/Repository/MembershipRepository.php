<?php

namespace App\Repository;

use App\Entity\Etudiant;
use App\Entity\Group;
use App\Entity\Membership;
use App\Enum\GroupRole;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Membership>
 */
class MembershipRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Membership::class);
    }

    public function findOneFor(Group $groupe, Etudiant $etudiant): ?Membership
    {
        return $this->findOneBy(['groupe' => $groupe, 'etudiant' => $etudiant]);
    }

    public function countMembers(Group $groupe): int
    {
        return $this->count(['groupe' => $groupe]);
    }

    public function countAdmins(Group $groupe): int
    {
        return $this->count(['groupe' => $groupe, 'role' => GroupRole::ADMIN]);
    }

    /**
     * Roles of a student in every group they belong to: [groupId => GroupRole].
     * Used to flag "estMembre / estAdmin" on a list of groups in ONE query.
     *
     * @return array<int, GroupRole>
     */
    public function rolesByGroupFor(Etudiant $etudiant): array
    {
        $rows = $this->createQueryBuilder('m')
            ->select('IDENTITY(m.groupe) AS groupId', 'm.role AS role')
            ->where('m.etudiant = :e')
            ->setParameter('e', $etudiant)
            ->getQuery()
            ->getArrayResult();

        $roles = [];
        foreach ($rows as $row) {
            $roles[(int) $row['groupId']] = $row['role'] instanceof GroupRole ? $row['role'] : GroupRole::from($row['role']);
        }

        return $roles;
    }

    /** @return Membership[] admins first, then by join date */
    public function findMembersOf(Group $groupe): array
    {
        return $this->createQueryBuilder('m')
            ->addSelect('e')
            ->join('m.etudiant', 'e')
            ->where('m.groupe = :g')
            ->setParameter('g', $groupe)
            ->orderBy('m.role', 'ASC') // "ADMIN" < "MEMBRE"
            ->addOrderBy('m.joinedAt', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
