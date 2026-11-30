<?php

namespace App\Service;

use App\Entity\Commentaire;
use App\Entity\Etudiant;
use App\Entity\Ressource;
use App\Enum\GroupRole;
use App\Enum\TypeRessource;

/** JSON shape of resources and comments. Student data = public subset only (never the email). */
final class RessourcePresenter
{
    /**
     * @param array<int, GroupRole> $myRoles my role per group id (for "peutSupprimer")
     * @param array<int, true>      $likedIds resources I like
     */
    public function summary(Ressource $r, Etudiant $me, array $myRoles, array $likedIds = []): array
    {
        $isDocument = $r->getType() === TypeRessource::DOCUMENT;

        return [
            'id' => $r->getId(),
            'titre' => $r->getTitre(),
            'description' => $r->getDescription(),
            'type' => $r->getType()->value,
            'url' => $isDocument ? null : $r->getUrl(),
            'domaine' => $isDocument ? null : (parse_url((string) $r->getUrl(), \PHP_URL_HOST) ?: null),
            'fichier' => $isDocument ? [
                'nom' => $r->getNomFichier(),
                'extension' => strtolower(pathinfo((string) $r->getNomFichier(), \PATHINFO_EXTENSION)),
                'taille' => $r->getTaille(),
            ] : null,
            'tags' => $r->getTags(),
            'createdAt' => $r->getCreatedAt()->format(\DATE_ATOM),
            'auteur' => $this->student($r->getAuteur()),
            'groupe' => ['id' => $r->getGroupe()->getId(), 'nom' => $r->getGroupe()->getNom()],
            'likes' => $r->getNombreLikes(),
            'aimeParMoi' => isset($likedIds[$r->getId()]),
            'commentaires' => $r->getNombreCommentaires(),
            'peutSupprimer' => $r->estDeAuteur($me) || ($myRoles[$r->getGroupe()->getId()] ?? null) === GroupRole::ADMIN,
        ];
    }

    public function detail(Ressource $r, Etudiant $me, array $myRoles, array $likedIds): array
    {
        $isAdmin = ($myRoles[$r->getGroupe()->getId()] ?? null) === GroupRole::ADMIN;

        return $this->summary($r, $me, $myRoles, $likedIds) + [
            'commentairesListe' => array_map(
                fn (Commentaire $c) => $this->comment($c, $me, $isAdmin),
                $r->getCommentaires()->toArray(),
            ),
        ];
    }

    public function comment(Commentaire $c, Etudiant $me, bool $isGroupAdmin): array
    {
        return [
            'id' => $c->getId(),
            'contenu' => $c->getContenu(),
            'createdAt' => $c->getCreatedAt()->format(\DATE_ATOM),
            'auteur' => $this->student($c->getAuteur()),
            'peutSupprimer' => $c->getAuteur()?->getId() === $me->getId() || $isGroupAdmin,
        ];
    }

    private function student(?Etudiant $e): ?array
    {
        return $e === null ? null : [
            'id' => $e->getId(),
            'prenom' => $e->getPrenom(),
            'nom' => $e->getNom(),
            'photo' => $e->getPhoto(),
        ];
    }
}
