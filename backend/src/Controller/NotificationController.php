<?php

namespace App\Controller;

use App\Entity\Etudiant;
use App\Entity\Notification;
use App\Enum\TypeNotification;
use App\Repository\NotificationRepository;
use App\Service\NotificationPresenter;
use App\Service\Notifier;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Sprint 7 – Notifications. A student only ever sees and changes their own (404 otherwise).
 * New notifications also arrive in real time on the Mercure topic /etudiants/{id}.
 */
#[Route('/api/notifications')]
class NotificationController extends AbstractController
{
    public function __construct(
        private readonly NotificationRepository $notifications,
        private readonly NotificationPresenter $presenter,
        private readonly Notifier $notifier,
        private readonly EntityManagerInterface $em,
    ) {
    }

    /** GET /api/notifications?page=1&limit=20&nonLues=1 → { items, nonLues, total, page, pages } */
    #[Route('', name: 'api_notifications_list', methods: ['GET'])]
    public function list(Request $request, #[CurrentUser] Etudiant $me): JsonResponse
    {
        $this->notifier->createReminders($me);

        $page = max(1, $request->query->getInt('page', 1));
        $limit = min(50, max(1, $request->query->getInt('limit', 20)));
        $result = $this->notifications->pageFor($me, $request->query->getBoolean('nonLues'), $page, $limit);

        return $this->json([
            'items' => array_map($this->presenter->present(...), $result['items']),
            'nonLues' => $this->notifier->unreadCount($me),
            'total' => $result['total'],
            'page' => $page,
            'pages' => max(1, (int) ceil($result['total'] / $limit)),
        ]);
    }

    /** POST /api/notifications/{id}/lue */
    #[Route('/{id}/lue', name: 'api_notifications_read', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function read(int $id, #[CurrentUser] Etudiant $me): JsonResponse
    {
        $notification = $this->mine($id, $me);
        if (!$notification->isLue()) {
            $notification->marquerLue();
            $this->em->flush();
        }

        return $this->json($this->presenter->present($notification) + ['nonLues' => $this->notifier->unreadCount($me)]);
    }

    /** POST /api/notifications/tout-lire */
    #[Route('/tout-lire', name: 'api_notifications_read_all', methods: ['POST'])]
    public function readAll(#[CurrentUser] Etudiant $me): JsonResponse
    {
        $this->notifier->markRead($me);

        return $this->json(['nonLues' => 0]);
    }

    /** DELETE /api/notifications/{id} */
    #[Route('/{id}', name: 'api_notifications_delete', requirements: ['id' => '\d+'], methods: ['DELETE'])]
    public function delete(int $id, #[CurrentUser] Etudiant $me): Response
    {
        $this->em->remove($this->mine($id, $me));
        $this->em->flush();

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    /** GET /api/notifications/preferences → { messages: true, groupes: true, evenements: false, ressources: true } */
    #[Route('/preferences', name: 'api_notifications_prefs', methods: ['GET'])]
    public function preferences(#[CurrentUser] Etudiant $me): JsonResponse
    {
        return $this->json($this->prefs($me));
    }

    /** PUT /api/notifications/preferences — same shape; missing categories stay unchanged. */
    #[Route('/preferences', name: 'api_notifications_prefs_update', methods: ['PUT'])]
    public function updatePreferences(Request $request, #[CurrentUser] Etudiant $me): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        if (!\is_array($data)) {
            return $this->json(['code' => 400, 'message' => 'Corps JSON attendu.'], Response::HTTP_BAD_REQUEST);
        }

        $off = $me->getNotificationsCoupees();
        foreach ($data as $categorie => $enabled) {
            if (!\in_array($categorie, TypeNotification::CATEGORIES, true) || !\is_bool($enabled)) {
                return $this->json(
                    ['code' => 422, 'message' => 'Données invalides.', 'violations' => [['propertyPath' => (string) $categorie, 'title' => 'Catégorie inconnue ou valeur non booléenne.']]],
                    Response::HTTP_UNPROCESSABLE_ENTITY,
                );
            }
            $off = $enabled ? array_diff($off, [$categorie]) : [...$off, $categorie];
        }
        $me->setNotificationsCoupees($off);
        $this->em->flush();

        return $this->json($this->prefs($me));
    }

    private function prefs(Etudiant $me): array
    {
        $prefs = [];
        foreach (TypeNotification::CATEGORIES as $categorie) {
            $prefs[$categorie] = $me->veutNotifications($categorie);
        }

        return $prefs;
    }

    private function mine(int $id, Etudiant $me): Notification
    {
        $notification = $this->notifications->find($id);
        // Someone else's notification: 404, not 403 (don't reveal that it exists).
        if ($notification === null || $notification->getDestinataire()->getId() !== $me->getId()) {
            throw $this->createNotFoundException('Notification introuvable.');
        }

        return $notification;
    }
}
