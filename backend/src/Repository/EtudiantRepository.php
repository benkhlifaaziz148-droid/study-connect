<?php

namespace App\Repository;

use App\Entity\Etudiant;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;

/**
 * @extends ServiceEntityRepository<Etudiant>
 */
class EtudiantRepository extends ServiceEntityRepository implements PasswordUpgraderInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Etudiant::class);
    }

    /**
     * Skills already used by students, most used first, optionally filtered by a prefix/substring.
     * (JSON column: aggregated in PHP — fine at the scale of one department.)
     *
     * @return list<array{nom: string, count: int}>
     */
    public function findCompetenceSuggestions(string $query = '', int $limit = 10): array
    {
        $rows = $this->createQueryBuilder('e')->select('e.competences')->getQuery()->getArrayResult();

        $counts = [];
        $labels = [];
        foreach ($rows as $row) {
            foreach ($row['competences'] ?? [] as $tag) {
                $key = mb_strtolower((string) $tag);
                if ($query !== '' && !str_contains($key, $query)) {
                    continue;
                }
                $counts[$key] = ($counts[$key] ?? 0) + 1;
                $labels[$key] ??= (string) $tag;
            }
        }

        // Most used first; tags starting with the query before those only containing it.
        uksort($counts, function (string $a, string $b) use ($counts, $query): int {
            if ($query !== '') {
                $byPrefix = (int) str_starts_with($b, $query) <=> (int) str_starts_with($a, $query);
                if ($byPrefix !== 0) {
                    return $byPrefix;
                }
            }

            return [$counts[$b], $a] <=> [$counts[$a], $b];
        });

        $result = [];
        foreach (array_slice($counts, 0, $limit, true) as $key => $count) {
            $result[] = ['nom' => $labels[$key], 'count' => $count];
        }

        return $result;
    }

    /** Lets Symfony re-hash a password automatically when the hashing algorithm improves. */
    public function upgradePassword(PasswordAuthenticatedUserInterface $user, string $newHashedPassword): void
    {
        if (!$user instanceof Etudiant) {
            throw new UnsupportedUserException(sprintf('Unsupported user "%s".', $user::class));
        }

        $user->setMotDePasse($newHashedPassword);
        $this->getEntityManager()->flush();
    }
}
