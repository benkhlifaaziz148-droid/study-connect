<?php

namespace App\Controller;

use App\Dto\QuestionRequest;
use App\Entity\Etudiant;
use App\Entity\Ressource;
use App\Repository\GroupRepository;
use App\Repository\MembershipRepository;
use App\Repository\RessourceRepository;
use App\Security\Voter\GroupVoter;
use App\Security\Voter\RessourceVoter;
use App\Service\Assistant\AssistantClient;
use App\Service\Assistant\AssistantException;
use App\Service\Assistant\AssistantSync;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * AI assistant: answers from the documents of MY groups, or from general knowledge when they
 * do not help (the answer then has no source).
 *
 * Security: the documents are chosen HERE, from the memberships in the database, for every
 * question. The AI service only searches in that list, so a student who leaves a group (or
 * a deleted resource) is excluded immediately.
 */
#[Route('/api/assistant')]
class AssistantController extends AbstractController
{
    public function __construct(
        private readonly RessourceRepository $ressources,
        private readonly MembershipRepository $memberships,
        private readonly GroupRepository $groups,
    ) {
    }

    /** GET /api/assistant?groupe=7 — my documents and whether the assistant has read them. */
    #[Route('', name: 'api_assistant', methods: ['GET'])]
    public function state(Request $request, #[CurrentUser] Etudiant $me, AssistantSync $sync): JsonResponse
    {
        $documents = $this->documents($me, $request->query->getInt('groupe') ?: null, null);
        $statuses = $sync->statuses($documents);

        return $this->json([
            'disponible' => $statuses !== null,
            'documents' => $statuses === null ? [] : array_map(fn (Ressource $r) => [
                'id' => $r->getId(),
                'titre' => $r->getTitre(),
                'statut' => $statuses[$r->getId()],
            ], $documents),
        ]);
    }

    /** POST /api/assistant/questions {question, groupe?, ressource?} → {reponse, sources} */
    #[Route('/questions', name: 'api_assistant_ask', methods: ['POST'])]
    public function ask(
        #[MapRequestPayload] QuestionRequest $data,
        #[CurrentUser] Etudiant $me,
        AssistantClient $assistant,
        #[Target('assistant_question.limiter')] RateLimiterFactoryInterface $limiter,
    ): JsonResponse {
        $documents = [];
        foreach ($this->documents($me, $data->groupe, $data->ressource) as $r) {
            $documents[$r->getId()] = $r;
        }
        if (!$limiter->create('student-' . $me->getId())->consume()->isAccepted()) {
            return $this->error('Vous posez trop de questions. Patientez une minute.', Response::HTTP_TOO_MANY_REQUESTS);
        }

        try {
            $answer = $assistant->ask($data->question, array_keys($documents));
        } catch (AssistantException $e) {
            return $this->error($e->getMessage(), $e->status);
        }

        $sources = [];
        foreach ($answer['sources'] as $source) {
            $r = $documents[$source['document']] ?? null;
            if ($r !== null) {
                $paged = strtolower(pathinfo((string) $r->getNomFichier(), \PATHINFO_EXTENSION)) !== 'docx';
                $sources[] = [
                    'numero' => $source['number'],
                    'ressource' => ['id' => $r->getId(), 'titre' => $r->getTitre()],
                    'page' => $paged ? $source['page'] : null, // Word files have no page numbers
                ];
            }
        }

        return $this->json(['reponse' => $answer['answer'], 'sources' => $sources]);
    }

    /** @return Ressource[] the documents I may read: one resource, one group, or all my groups */
    private function documents(Etudiant $me, ?int $groupId, ?int $ressourceId): array
    {
        if ($ressourceId !== null) {
            $ressource = $this->ressources->find($ressourceId) ?? throw $this->createNotFoundException('Ressource introuvable.');
            $this->denyAccessUnlessGranted(RessourceVoter::VIEW, $ressource, 'Ressource réservée aux membres du groupe.');

            return AssistantClient::supports($ressource) ? [$ressource] : [];
        }
        if ($groupId !== null) {
            $group = $this->groups->find($groupId) ?? throw $this->createNotFoundException('Groupe introuvable.');
            $this->denyAccessUnlessGranted(GroupVoter::MEMBER, $group, 'Les ressources sont réservées aux membres du groupe.');

            return $this->ressources->documentsOfGroups([$groupId]);
        }

        return $this->ressources->documentsOfGroups(array_keys($this->memberships->rolesByGroupFor($me)));
    }

    private function error(string $message, int $status): JsonResponse
    {
        return $this->json(['code' => $status, 'message' => $message], $status);
    }
}
