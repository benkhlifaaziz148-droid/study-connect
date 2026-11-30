<?php

namespace App\Controller;

use App\Entity\Etudiant;
use App\Entity\Group;
use App\Repository\GroupRepository;
use App\Repository\MembershipRepository;
use App\Repository\MessageRepository;
use App\Service\GroupPresenter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

class ConversationController extends AbstractController
{
    /**
     * GET /api/conversations — the "Messages" inbox: one entry per group I belong to,
     * with its latest message, most recent activity first (groups without messages last).
     */
    #[Route('/api/conversations', name: 'api_conversations', methods: ['GET'])]
    public function list(
        #[CurrentUser] Etudiant $me,
        MembershipRepository $memberships,
        GroupRepository $groups,
        MessageRepository $messages,
        GroupPresenter $presenter,
    ): JsonResponse {
        $myRoles = $memberships->rolesByGroupFor($me);
        $myGroups = $groups->findBy(['id' => array_keys($myRoles)]);
        $latest = $messages->findLatestByGroup(array_keys($myRoles));

        $items = array_map(function (Group $g) use ($latest, $presenter, $myRoles) {
            $m = $latest[$g->getId()] ?? null;
            $a = $m?->getAuteur();

            return [
                'groupe' => $presenter->summary($g, $myRoles),
                'dernierMessage' => $m === null ? null : [
                    'id' => $m->getId(),
                    // Short preview on one line.
                    'apercu' => mb_strimwidth(preg_replace('/\s+/u', ' ', $m->getContenu()) ?? '', 0, 120, '…'),
                    'createdAt' => $m->getCreatedAt()->format(\DATE_ATOM),
                    'auteur' => $a === null ? null : ['id' => $a->getId(), 'prenom' => $a->getPrenom()],
                ],
            ];
        }, $myGroups);

        usort($items, function (array $x, array $y) {
            $ix = $x['dernierMessage']['id'] ?? 0;
            $iy = $y['dernierMessage']['id'] ?? 0;

            return $iy <=> $ix ?: strcmp($x['groupe']['nom'], $y['groupe']['nom']);
        });

        return $this->json($items);
    }
}
