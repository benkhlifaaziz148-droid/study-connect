<?php

namespace App\Controller;

use App\Dto\UpdateProfileRequest;
use App\Entity\Etudiant;
use App\Repository\EtudiantRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Module 2 – Profil utilisateur. Every route requires the JWT (see security.yaml).
 */
#[Route('/api')]
class ProfileController extends AbstractController
{
    /** modifierProfil(): PUT /api/me — returns the updated full profile. */
    #[Route('/me', name: 'api_me_update', methods: ['PUT'])]
    public function update(
        #[MapRequestPayload] UpdateProfileRequest $data,
        #[CurrentUser] Etudiant $etudiant,
        EntityManagerInterface $em,
    ): JsonResponse {
        $etudiant
            ->setPrenom($data->prenom)
            ->setNom($data->nom)
            ->setFiliere($data->filiere)
            ->setAnnee($data->annee)
            ->setBiographie($data->biographie)
            ->setCompetences($data->competences);

        $em->flush();

        return $this->json($etudiant, context: ['groups' => ['etudiant:read']]);
    }

    /** Public profile, visible to every logged-in member. Never contains the email. */
    #[Route('/etudiants/{id}', name: 'api_etudiant_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(int $id, EtudiantRepository $etudiants): JsonResponse
    {
        $etudiant = $etudiants->find($id);
        if ($etudiant === null) {
            return $this->json(['code' => 404, 'message' => 'Étudiant introuvable.'], 404);
        }

        return $this->json($etudiant, context: ['groups' => ['etudiant:public']]);
    }

    /**
     * GET /api/competences?q=sym — skill suggestions for the tag input,
     * built from the skills students already listed, most used first.
     */
    #[Route('/competences', name: 'api_competences', methods: ['GET'])]
    public function competences(Request $request, EtudiantRepository $etudiants): JsonResponse
    {
        $query = mb_strtolower(trim((string) $request->query->get('q', '')));
        $limit = min(20, max(1, $request->query->getInt('limit', 10)));

        return $this->json($etudiants->findCompetenceSuggestions($query, $limit));
    }
}
