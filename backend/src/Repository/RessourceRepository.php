<?php

namespace App\Repository;

use App\Entity\Etudiant;
use App\Entity\Group;
use App\Entity\Like;
use App\Entity\Ressource;
use App\Enum\TypeRessource;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Ressource>
 */
class RessourceRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Ressource::class);
    }

    /**
     * Search in the given groups (a student only ever sees the resources of their own groups).
     *  - keyword: title, description or tags (case-insensitive)
     *  - tag:     exact tag ("symfony" matches "Symfony")
     *  - type:    DOCUMENT or LIEN
     * Newest first, paginated.
     *
     * @param int[] $groupIds
     * @return array{items: Ressource[], total: int}
     */
    public function search(array $groupIds, string $keyword = '', ?string $tag = null, ?TypeRessource $type = null, int $page = 1, int $limit = 10): array
    {
        if ($groupIds === []) {
            return ['items' => [], 'total' => 0];
        }

        $qb = $this->createQueryBuilder('r')
            ->addSelect('a', 'g')
            ->leftJoin('r.auteur', 'a')
            ->join('r.groupe', 'g')
            ->where('r.groupe IN (:groups)')
            ->setParameter('groups', $groupIds)
            ->orderBy('r.createdAt', 'DESC')
            ->addOrderBy('r.id', 'DESC')
            ->setFirstResult(($page - 1) * $limit)
            ->setMaxResults($limit);

        $keyword = mb_strtolower(trim($keyword));
        if ($keyword !== '') {
            $qb->andWhere('LOWER(r.titre) LIKE :kw OR LOWER(r.description) LIKE :kw OR LOWER(r.tags) LIKE :kw')
                ->setParameter('kw', '%' . addcslashes($keyword, '%_\\') . '%');
        }
        if ($tag !== null && trim($tag) !== '') {
            // tags is a JSON array: ["Symfony","PFE"] → match the quoted value.
            $qb->andWhere('LOWER(r.tags) LIKE :tag')
                ->setParameter('tag', '%"' . addcslashes(mb_strtolower(ltrim(trim($tag), '#')), '%_\\"') . '"%');
        }
        if ($type !== null) {
            $qb->andWhere('r.type = :type')->setParameter('type', $type);
        }

        $paginator = new Paginator($qb, fetchJoinCollection: false);

        return ['items' => iterator_to_array($paginator), 'total' => \count($paginator)];
    }

    /**
     * Ids (among $ressources) that $etudiant likes — one query for a whole page.
     *
     * @param Ressource[] $ressources
     * @return array<int, true>
     */
    public function likedBy(Etudiant $etudiant, array $ressources): array
    {
        if ($ressources === []) {
            return [];
        }

        $rows = $this->getEntityManager()->createQueryBuilder()
            ->select('IDENTITY(l.ressource) AS id')
            ->from(Like::class, 'l')
            ->where('l.etudiant = :e AND l.ressource IN (:r)')
            ->setParameter('e', $etudiant)
            ->setParameter('r', $ressources)
            ->getQuery()
            ->getArrayResult();

        return array_fill_keys(array_map('intval', array_column($rows, 'id')), true);
    }

    /** Stored file names of a group's documents (to delete the files when the group is deleted). @return string[] */
    public function filePathsOfGroup(Group $group): array
    {
        $rows = $this->createQueryBuilder('r')
            ->select('r.cheminFichier')
            ->where('r.groupe = :g AND r.cheminFichier IS NOT NULL')
            ->setParameter('g', $group)
            ->getQuery()
            ->getArrayResult();

        return array_column($rows, 'cheminFichier');
    }

    public function findLike(Ressource $ressource, Etudiant $etudiant): ?Like
    {
        return $this->getEntityManager()->getRepository(Like::class)->findOneBy(['ressource' => $ressource, 'etudiant' => $etudiant]);
    }
}
