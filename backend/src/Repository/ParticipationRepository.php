<?php

namespace App\Repository;

use App\Entity\Etudiant;
use App\Entity\Evenement;
use App\Entity\Participation;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Participation>
 */
class ParticipationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Participation::class);
    }

    public function findOneFor(Evenement $evenement, Etudiant $etudiant): ?Participation
    {
        return $this->findOneBy(['evenement' => $evenement, 'etudiant' => $etudiant]);
    }

    /**
     * Number of participants per event, in one query (no N+1 on the list page).
     *
     * @param Evenement[] $evenements
     *
     * @return array<int, int>
     */
    public function countsFor(array $evenements): array
    {
        if ($evenements === []) {
            return [];
        }

        $rows = $this->createQueryBuilder('p')
            ->select('IDENTITY(p.evenement) AS id', 'COUNT(p.id) AS n')
            ->where('p.evenement IN (:events)')->setParameter('events', $evenements)
            ->groupBy('p.evenement')
            ->getQuery()
            ->getArrayResult();

        return array_column(array_map(fn ($r) => [(int) $r['id'], (int) $r['n']], $rows), 1, 0);
    }

    /**
     * My participations among these events, by event id.
     *
     * @param Evenement[] $evenements
     *
     * @return array<int, Participation>
     */
    public function mineAmong(Etudiant $me, array $evenements): array
    {
        if ($evenements === []) {
            return [];
        }

        $mine = [];
        foreach ($this->findBy(['etudiant' => $me, 'evenement' => $evenements]) as $p) {
            $mine[$p->getEvenement()->getId()] = $p;
        }

        return $mine;
    }

    /**
     * My registrations to events not finished yet (sent to Google Agenda right after connecting).
     *
     * @return Participation[]
     */
    public function upcomingFor(Etudiant $etudiant): array
    {
        return $this->createQueryBuilder('p')
            ->join('p.evenement', 'e')->addSelect('e')
            ->where('p.etudiant = :me')->setParameter('me', $etudiant)
            ->andWhere('e.fin > :now')->setParameter('now', new \DateTimeImmutable('now', new \DateTimeZone('UTC')))
            ->orderBy('e.debut', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Participations of a student in the upcoming events of one group (when they leave the group).
     *
     * @return Participation[]
     */
    public function upcomingInGroupFor(Etudiant $etudiant, int $groupId): array
    {
        return $this->createQueryBuilder('p')
            ->join('p.evenement', 'e')
            ->where('p.etudiant = :me')->setParameter('me', $etudiant)
            ->andWhere('IDENTITY(e.groupe) = :g')->setParameter('g', $groupId)
            ->andWhere('e.fin > :now')->setParameter('now', new \DateTimeImmutable('now', new \DateTimeZone('UTC')))
            ->getQuery()
            ->getResult();
    }

    /** Forget every "is in Google Agenda" mark of a student (after disconnecting). */
    public function clearSyncFor(Etudiant $etudiant): void
    {
        $this->createQueryBuilder('p')
            ->update()
            ->set('p.googleSyncedAt', 'NULL')
            ->where('p.etudiant = :me')->setParameter('me', $etudiant)
            ->getQuery()
            ->execute();
    }
}
