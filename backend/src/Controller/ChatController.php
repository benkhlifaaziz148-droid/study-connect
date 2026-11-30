<?php

namespace App\Controller;

use App\Dto\MessageRequest;
use App\Entity\Etudiant;
use App\Entity\Group;
use App\Entity\Message;
use App\Repository\GroupRepository;
use App\Repository\MessageRepository;
use App\Security\Voter\GroupVoter;
use App\Service\RealtimePublisher;
use Doctrine\ORM\EntityManagerInterface;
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
 * Module 4 – Chat of a work group. Members only (GroupVoter::CHAT → 403 otherwise).
 *
 * Flow of a message: POST here → saved in MySQL → published to the Mercure hub →
 * pushed instantly to every member who has the chat open (Server-Sent Events).
 */
#[Route('/api/groupes/{id}', requirements: ['id' => '\d+'])]
class ChatController extends AbstractController
{
    public function __construct(
        private readonly GroupRepository $groups,
        private readonly MessageRepository $messages,
        private readonly RealtimePublisher $realtime,
    ) {
    }

    /**
     * GET /api/groupes/{id}/messages?avant=120&limit=30   → older page (scroll up)
     * GET /api/groupes/{id}/messages?apres=150            → messages missed while disconnected
     */
    #[Route('/messages', name: 'api_chat_list', methods: ['GET'])]
    public function list(int $id, Request $request): JsonResponse
    {
        $group = $this->findGroupForChat($id);
        $limit = min(100, max(1, $request->query->getInt('limit', 30)));
        $before = $request->query->getInt('avant') ?: null;
        $after = $request->query->getInt('apres') ?: null;

        $page = $this->messages->findPage($group, $before, $after, $limit);
        $oldest = $page[0] ?? null;

        return $this->json([
            'items' => array_map($this->present(...), $page),
            // Only meaningful when scrolling back in time.
            'hasMore' => $after === null && $oldest !== null && $this->messages->hasOlderThan($group, $oldest->getId()),
            'topic' => RealtimePublisher::groupTopic($group->getId()),
        ]);
    }

    /** POST /api/groupes/{id}/messages {contenu} — max 10 messages per 10 s per student. */
    #[Route('/messages', name: 'api_chat_send', methods: ['POST'])]
    public function send(
        int $id,
        #[MapRequestPayload] MessageRequest $data,
        #[CurrentUser] Etudiant $me,
        EntityManagerInterface $em,
        #[Target('chat_message.limiter')] RateLimiterFactoryInterface $limiter,
    ): JsonResponse {
        $group = $this->findGroupForChat($id);

        if (!$limiter->create('student-' . $me->getId())->consume()->isAccepted()) {
            return $this->json(
                ['code' => 429, 'message' => 'Vous envoyez trop de messages. Patientez quelques secondes.'],
                Response::HTTP_TOO_MANY_REQUESTS,
            );
        }

        $message = new Message($group, $me, $data->contenu);
        $em->persist($message);
        $em->flush();

        $payload = $this->present($message);
        $this->realtime->publish(RealtimePublisher::groupTopic($group->getId()), ['type' => 'message', 'message' => $payload]);

        return $this->json($payload, Response::HTTP_CREATED);
    }

    /**
     * POST /api/groupes/{id}/ecrit — "X est en train d'écrire…".
     * Published to the members but never saved. At most 1 every 2 s per student (extra calls are ignored).
     */
    #[Route('/ecrit', name: 'api_chat_typing', methods: ['POST'])]
    public function typing(
        int $id,
        #[CurrentUser] Etudiant $me,
        #[Target('chat_typing.limiter')] RateLimiterFactoryInterface $limiter,
    ): Response {
        $group = $this->findGroupForChat($id);

        if ($limiter->create(sprintf('student-%d-group-%d', $me->getId(), $group->getId()))->consume()->isAccepted()) {
            $this->realtime->publish(RealtimePublisher::groupTopic($group->getId()), [
                'type' => 'typing',
                'etudiant' => ['id' => $me->getId(), 'prenom' => $me->getPrenom()],
            ]);
        }

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    private function findGroupForChat(int $id): Group
    {
        $group = $this->groups->find($id) ?? throw $this->createNotFoundException('Groupe introuvable.');
        $this->denyAccessUnlessGranted(GroupVoter::CHAT, $group, 'La discussion est réservée aux membres du groupe.');

        return $group;
    }

    /** Public data only (no email). The content is plain text: the frontend never renders it as HTML. */
    private function present(Message $m): array
    {
        $a = $m->getAuteur();

        return [
            'id' => $m->getId(),
            'contenu' => $m->getContenu(),
            'createdAt' => $m->getCreatedAt()->format(\DATE_ATOM),
            'auteur' => $a === null ? null : [
                'id' => $a->getId(),
                'prenom' => $a->getPrenom(),
                'nom' => $a->getNom(),
                'photo' => $a->getPhoto(),
            ],
        ];
    }
}
