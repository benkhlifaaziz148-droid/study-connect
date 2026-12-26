<?php

namespace App\Controller;

use App\Entity\Etudiant;
use App\Repository\MembershipRepository;
use App\Service\RealtimePublisher;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Mercure\Authorization;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

class MercureController extends AbstractController
{
    /**
     * GET /api/mercure/auth — gives the browser the right to receive real-time updates.
     *
     * Sets the "mercureAuthorization" cookie (HttpOnly, path /.well-known/mercure): a short-lived
     * JWT signed with the hub's secret that lists ONLY the topics this student may receive
     * (their groups' chats + their personal topic). The hub refuses every other private topic.
     * Called again by the frontend after joining/leaving a group.
     */
    #[Route('/api/mercure/auth', name: 'api_mercure_auth', methods: ['GET'])]
    public function auth(
        Request $request,
        #[CurrentUser] Etudiant $me,
        MembershipRepository $memberships,
        Authorization $authorization,
        HubInterface $hub,
    ): JsonResponse {
        $topics = [RealtimePublisher::studentTopic($me->getId())];
        foreach (array_keys($memberships->rolesByGroupFor($me)) as $groupId) {
            $topics[] = RealtimePublisher::groupTopic($groupId);
        }

        $response = $this->json(['hubUrl' => $hub->getPublicUrl(), 'topics' => $topics]);
        $response->headers->setCookie($authorization->createCookie($request, $topics)->withSecure($request->isSecure()));

        return $response;
    }
}
