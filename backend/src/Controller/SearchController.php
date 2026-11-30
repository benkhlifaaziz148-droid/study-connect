<?php

namespace App\Controller;

use App\Entity\Etudiant;
use App\Entity\Evenement;
use App\Entity\Group;
use App\Entity\Ressource;
use App\Enum\TypeRessource;
use App\Repository\EtudiantRepository;
use App\Repository\EvenementRepository;
use App\Repository\GroupRepository;
use App\Repository\MembershipRepository;
use App\Repository\RessourceRepository;
use App\Service\GroupPresenter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Global search of the top bar: groups, resources, students and events in one call.
 * Each section respects the module's rules: resources of MY groups only, events I may see
 * (public + my groups, upcoming), students = public profile data (never the email).
 */
class SearchController extends AbstractController
{
    public const MIN_LENGTH = 2;

    /** GET /api/recherche?q=symfony&limit=5 → { q, groupes, ressources, etudiants, evenements, totaux } */
    #[Route('/api/recherche', name: 'api_search', methods: ['GET'])]
    public function search(
        Request $request,
        #[CurrentUser] Etudiant $me,
        GroupRepository $groups,
        RessourceRepository $ressources,
        EtudiantRepository $etudiants,
        EvenementRepository $evenements,
        MembershipRepository $memberships,
        GroupPresenter $groupPresenter,
    ): JsonResponse {
        $q = trim(preg_replace('/\s+/u', ' ', (string) $request->query->get('q', '')) ?? '');
        $q = mb_substr($q, 0, 100);
        $limit = min(20, max(1, $request->query->getInt('limit', 5)));

        $empty = ['q' => $q, 'groupes' => [], 'ressources' => [], 'etudiants' => [], 'evenements' => [], 'totaux' => ['groupes' => 0, 'ressources' => 0, 'etudiants' => 0, 'evenements' => 0]];
        if (mb_strlen($q) < self::MIN_LENGTH) {
            return $this->json($empty);
        }

        $myRoles = $memberships->rolesByGroupFor($me);
        $foundGroups = $groups->search(keyword: $q, page: 1, limit: $limit);
        $foundRessources = $ressources->search(array_keys($myRoles), $q, null, null, 1, $limit);
        $foundStudents = $etudiants->search($q, $me, $limit);
        $foundEvents = $evenements->searchVisible(array_keys($myRoles), $q, $limit);

        return $this->json([
            'q' => $q,
            'groupes' => array_map(fn (Group $g) => $groupPresenter->summary($g, $myRoles), $foundGroups['items']),
            'ressources' => array_map(fn (Ressource $r) => [
                'id' => $r->getId(),
                'titre' => $r->getTitre(),
                'type' => $r->getType()->value,
                'extension' => $r->getType() === TypeRessource::DOCUMENT ? strtolower(pathinfo((string) $r->getNomFichier(), \PATHINFO_EXTENSION)) : null,
                'domaine' => $r->getType() === TypeRessource::LIEN ? (parse_url((string) $r->getUrl(), \PHP_URL_HOST) ?: null) : null,
                'groupe' => ['id' => $r->getGroupe()->getId(), 'nom' => $r->getGroupe()->getNom()],
            ], $foundRessources['items']),
            'etudiants' => array_map(fn (Etudiant $e) => [
                'id' => $e->getId(),
                'prenom' => $e->getPrenom(),
                'nom' => $e->getNom(),
                'photo' => $e->getPhoto(),
                'filiere' => $e->getFiliere()->value,
                'annee' => $e->getAnnee()->value,
                'competences' => \array_slice($e->getCompetences(), 0, 4),
            ], $foundStudents['items']),
            'evenements' => array_map(fn (Evenement $e) => [
                'id' => $e->getId(),
                'titre' => $e->getTitre(),
                'type' => $e->getType()->value,
                'debut' => $e->getDebut()->format(\DATE_ATOM),
                'fin' => $e->getFin()->format(\DATE_ATOM),
                'lieu' => $e->getLieu(),
                'groupe' => $e->getGroupe() !== null ? ['id' => $e->getGroupe()->getId(), 'nom' => $e->getGroupe()->getNom()] : null,
            ], $foundEvents['items']),
            'totaux' => [
                'groupes' => $foundGroups['total'],
                'ressources' => $foundRessources['total'],
                'etudiants' => $foundStudents['total'],
                'evenements' => $foundEvents['total'],
            ],
        ]);
    }
}
