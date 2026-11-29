<?php

namespace App\Repository;

use App\Entity\Etudiant;
use App\Entity\ResetPasswordToken;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ResetPasswordToken>
 */
class ResetPasswordTokenRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ResetPasswordToken::class);
    }

    /** Invalidate every pending token of a student (new request, or password changed). */
    public function deleteAllFor(Etudiant $etudiant): void
    {
        $this->createQueryBuilder('t')
            ->delete()
            ->where('t.etudiant = :etudiant')
            ->setParameter('etudiant', $etudiant)
            ->getQuery()
            ->execute();
    }
}
