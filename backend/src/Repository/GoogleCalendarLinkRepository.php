<?php

namespace App\Repository;

use App\Entity\Etudiant;
use App\Entity\GoogleCalendarLink;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<GoogleCalendarLink>
 */
class GoogleCalendarLinkRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, GoogleCalendarLink::class);
    }

    public function findFor(Etudiant $etudiant): ?GoogleCalendarLink
    {
        return $this->findOneBy(['etudiant' => $etudiant]);
    }
}
