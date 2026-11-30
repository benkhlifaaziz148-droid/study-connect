<?php

namespace App\Controller;

use App\Dto\GroupRequest;
use App\Entity\Etudiant;
use App\Entity\Group;
use App\Enum\Filiere;
use App\Exception\GroupRuleException;
use App\Repository\EtudiantRepository;
use App\Repository\GroupRepository;
use App\Repository\MembershipRepository;
use App\Repository\RessourceRepository;
use App\Service\RessourceFileStorage;
use App\Security\Voter\GroupVoter;
use App\Service\GroupMembershipService;
use App\Service\GroupPresenter;
use App\Service\EvenementCleanup;
use App\Service\Notifier;
use App\Enum\TypeNotification;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Module 3 – Groupes de travail. Every route requires the JWT.
 * Admin-only actions are checked by GroupVoter (403 otherwise).
 */
#[Route('/api/groupes')]
class GroupController extends AbstractController
{
    public function __construct(
        private readonly GroupRepository $groups,
        private readonly MembershipRepository $memberships,
        private readonly GroupMembershipService $service,
        private readonly GroupPresenter $presenter,
        private readonly EntityManagerInterface $em,
        private readonly Notifier $notifier,
    ) {
    }

    /**
     * GET /api/groupes?q=&filiere=DSI&statut=ouvert|complet&mine=1&page=1&limit=12
     */
    #[Route('', name: 'api_groupes_list', methods: ['GET'])]
    public function list(Request $request, #[CurrentUser] Etudiant $me): JsonResponse
    {
        $page = max(1, $request->query->getInt('page', 1));
        $limit = min(50, max(1, $request->query->getInt('limit', 12)));
        $statut = \in_array($request->query->get('statut'), ['ouvert', 'complet'], true) ? $request->query->get('statut') : null;

        $result = $this->groups->search(
            filiere: Filiere::tryFrom((string) $request->query->get('filiere', '')),
            keyword: (string) $request->query->get('q', ''),
            statut: $statut,
            memberOf: $request->query->getBoolean('mine') ? $me : null,
            page: $page,
            limit: $limit,
        );

        $myRoles = $this->memberships->rolesByGroupFor($me);

        return $this->json([
            'items' => array_map(fn (Group $g) => $this->presenter->summary($g, $myRoles), $result['items']),
            'total' => $result['total'],
            'page' => $page,
            'pages' => max(1, (int) ceil($result['total'] / $limit)),
        ]);
    }

    /**
     * GET /api/groupes/suggestions — "Ils cherchent des membres" on the dashboard:
     * open groups I am not in, best match first (shared tags with my skills, then my filière).
     */
    #[Route('/suggestions', name: 'api_groupes_suggestions', methods: ['GET'])]
    public function suggestions(Request $request, #[CurrentUser] Etudiant $me): JsonResponse
    {
        $limit = min(10, max(1, $request->query->getInt('limit', 3)));
        $candidates = $this->groups->search(statut: 'ouvert', notMemberOf: $me, limit: 100)['items'];

        $skills = array_map('mb_strtolower', $me->getCompetences());
        $scored = [];
        foreach ($candidates as $group) {
            $shared = array_values(array_filter($group->getTags(), fn (string $t) => \in_array(mb_strtolower($t), $skills, true)));
            $sameFiliere = $group->getFiliere() === null || $group->getFiliere() === $me->getFiliere();
            $scored[] = ['group' => $group, 'shared' => $shared, 'score' => \count($shared) * 2 + ($sameFiliere ? 1 : 0)];
        }
        usort($scored, fn (array $a, array $b) => $b['score'] <=> $a['score']);

        return $this->json(array_map(
            fn (array $s) => $this->presenter->summary($s['group']) + ['tagsCommuns' => $s['shared']],
            array_slice($scored, 0, $limit),
        ));
    }

    /** POST /api/groupes — the creator becomes administrator. */
    #[Route('', name: 'api_groupes_create', methods: ['POST'])]
    public function create(#[MapRequestPayload] GroupRequest $data, #[CurrentUser] Etudiant $me): JsonResponse
    {
        $group = new Group($me);
        $this->apply($group, $data);
        $this->service->create($group, $me);

        return $this->json($this->presenter->detail($group, $me), Response::HTTP_CREATED);
    }

    #[Route('/{id}', name: 'api_groupes_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(int $id, #[CurrentUser] Etudiant $me): JsonResponse
    {
        return $this->json($this->presenter->detail($this->find($id), $me));
    }

    /** PUT /api/groupes/{id} — admin only. The quota cannot go below the current member count. */
    #[Route('/{id}', name: 'api_groupes_update', requirements: ['id' => '\d+'], methods: ['PUT'])]
    public function update(int $id, #[MapRequestPayload] GroupRequest $data, #[CurrentUser] Etudiant $me): JsonResponse
    {
        $group = $this->find($id);
        $this->denyAccessUnlessGranted(GroupVoter::EDIT, $group, "Seul l'administrateur du groupe peut le modifier.");

        $count = $this->memberships->countMembers($group);
        if ($data->quota < $count) {
            return $this->json(['code' => 422, 'message' => 'Données invalides.', 'violations' => [[
                'propertyPath' => 'quota',
                'title' => sprintf('Le quota ne peut pas être inférieur au nombre actuel de membres (%d).', $count),
            ]]], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $this->apply($group, $data);
        $this->em->flush();

        return $this->json($this->presenter->detail($group, $me));
    }

    /** DELETE /api/groupes/{id} — admin only. Memberships are deleted with the group. */
    #[Route('/{id}', name: 'api_groupes_delete', requirements: ['id' => '\d+'], methods: ['DELETE'])]
    public function delete(int $id, RessourceRepository $ressources, RessourceFileStorage $storage, EvenementCleanup $evenements): Response
    {
        $group = $this->find($id);
        $this->denyAccessUnlessGranted(GroupVoter::DELETE, $group, "Seul l'administrateur du groupe peut le supprimer.");

        // Events are deleted by the database too, but must first leave the participants' Google Agenda.
        $evenements->beforeGroupDeleted($group);
        $members = array_map(fn ($m) => $m->getEtudiant(), $this->memberships->findMembersOf($group));
        $name = $group->getNom();
        $admin = $this->getUser();

        // Memberships, messages and resources are deleted by the database (ON DELETE CASCADE);
        // the resource FILES must be deleted from the disk too.
        $files = $ressources->filePathsOfGroup($group);

        $this->em->remove($group);
        $this->em->flush();

        foreach ($files as $file) {
            $storage->delete($file);
        }

        $this->notifier->notify($members, TypeNotification::GROUPE_SUPPRIME, $admin instanceof Etudiant ? $admin : null, \sprintf('Le groupe « %s » a été supprimé par son administrateur.', $name), '/groupes');

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    /** POST /api/groupes/{id}/rejoindre — refused if full (409) or already a member (409). */
    #[Route('/{id}/rejoindre', name: 'api_groupes_join', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function join(int $id, #[CurrentUser] Etudiant $me): JsonResponse
    {
        $group = $this->find($id);

        return $this->rule(function () use ($group, $me) {
            $this->service->join($group, $me);
            $this->notifier->notify(
                array_map(fn ($m) => $m->getEtudiant(), array_filter($this->memberships->findMembersOf($group), fn ($m) => $m->isAdmin())),
                TypeNotification::GROUPE_NOUVEAU_MEMBRE,
                $me,
                \sprintf('%s %s a rejoint « %s » (%d/%d membres).', $me->getPrenom(), $me->getNom(), $group->getNom(), $group->getMemberCount(), $group->getQuota()),
                '/groupes/' . $group->getId(),
            );

            return $this->json($this->presenter->detail($group, $me));
        });
    }

    /** POST /api/groupes/{id}/quitter */
    #[Route('/{id}/quitter', name: 'api_groupes_leave', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function leave(int $id, #[CurrentUser] Etudiant $me, EvenementCleanup $evenements): JsonResponse
    {
        $group = $this->find($id);

        return $this->rule(function () use ($group, $me, $evenements) {
            $this->service->leave($group, $me);
            $evenements->afterMemberLeft($group, $me);

            return $this->json($this->presenter->detail($group, $me));
        });
    }

    /** DELETE /api/groupes/{id}/membres/{etudiantId} — admin removes a member. */
    #[Route('/{id}/membres/{etudiantId}', name: 'api_groupes_remove_member', requirements: ['id' => '\d+', 'etudiantId' => '\d+'], methods: ['DELETE'])]
    public function removeMember(int $id, int $etudiantId, #[CurrentUser] Etudiant $me, EtudiantRepository $etudiants, EvenementCleanup $evenements): JsonResponse
    {
        $group = $this->find($id);
        $this->denyAccessUnlessGranted(GroupVoter::MANAGE_MEMBERS, $group, "Seul l'administrateur du groupe peut retirer un membre.");
        $target = $etudiants->find($etudiantId) ?? throw $this->createNotFoundException('Étudiant introuvable.');

        return $this->rule(function () use ($group, $me, $target, $evenements) {
            $this->service->removeMember($group, $me, $target);
            $evenements->afterMemberLeft($group, $target);
            $this->notifier->notify([$target], TypeNotification::GROUPE_RETIRE, $me, \sprintf('Vous avez été retiré du groupe « %s ».', $group->getNom()), '/groupes');

            return $this->json($this->presenter->detail($group, $me));
        });
    }

    /** POST /api/groupes/{id}/membres/{etudiantId}/admin — hand over the administrator role. */
    #[Route('/{id}/membres/{etudiantId}/admin', name: 'api_groupes_transfer_admin', requirements: ['id' => '\d+', 'etudiantId' => '\d+'], methods: ['POST'])]
    public function transferAdmin(int $id, int $etudiantId, #[CurrentUser] Etudiant $me, EtudiantRepository $etudiants): JsonResponse
    {
        $group = $this->find($id);
        $this->denyAccessUnlessGranted(GroupVoter::MANAGE_MEMBERS, $group, "Seul l'administrateur du groupe peut transférer ce rôle.");
        $target = $etudiants->find($etudiantId) ?? throw $this->createNotFoundException('Étudiant introuvable.');

        return $this->rule(function () use ($group, $me, $target) {
            $this->service->transferAdmin($group, $me, $target);
            $this->notifier->notify([$target], TypeNotification::GROUPE_ADMIN, $me, \sprintf('%s vous a nommé administrateur de « %s ».', $me->getPrenom(), $group->getNom()), '/groupes/' . $group->getId());

            return $this->json($this->presenter->detail($group, $me));
        });
    }

    private function find(int $id): Group
    {
        return $this->groups->find($id) ?? throw $this->createNotFoundException('Groupe introuvable.');
    }

    private function apply(Group $group, GroupRequest $data): void
    {
        $group->setNom($data->nom)
            ->setDescription($data->description)
            ->setFiliere($data->filiere)
            ->setQuota($data->quota)
            ->setTags($data->tags);
    }

    /** Runs a business action and turns a broken rule into a JSON error (409 by default). */
    private function rule(callable $action): JsonResponse
    {
        try {
            return $action();
        } catch (GroupRuleException $e) {
            return $this->json(['code' => $e->getStatusCode(), 'message' => $e->getMessage()], $e->getStatusCode());
        }
    }
}
