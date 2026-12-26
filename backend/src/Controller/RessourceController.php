<?php

namespace App\Controller;

use App\Dto\CommentaireRequest;
use App\Dto\RessourceRequest;
use App\Entity\Commentaire;
use App\Entity\Etudiant;
use App\Entity\Group;
use App\Entity\Like;
use App\Entity\Ressource;
use App\Enum\TypeRessource;
use App\Repository\GroupRepository;
use App\Repository\MembershipRepository;
use App\Repository\RessourceRepository;
use App\Security\Voter\GroupVoter;
use App\Security\Voter\RessourceVoter;
use App\Service\Assistant\AssistantClient;
use App\Service\RessourceFileStorage;
use App\Service\RessourcePresenter;
use App\Service\Notifier;
use App\Enum\TypeNotification;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Module 5 – Ressources pédagogiques. Members of the group only (RessourceVoter / GroupVoter).
 */
class RessourceController extends AbstractController
{
    public function __construct(
        private readonly RessourceRepository $ressources,
        private readonly MembershipRepository $memberships,
        private readonly RessourcePresenter $presenter,
        private readonly EntityManagerInterface $em,
        private readonly Notifier $notifier,
        private readonly AssistantClient $assistant,
    ) {
    }

    /**
     * GET /api/ressources?q=&tag=&type=DOCUMENT|LIEN&groupe=7&page=1&limit=10
     * Search across all MY groups (or one of them with ?groupe=). Paginated.
     */
    #[Route('/api/ressources', name: 'api_ressources_search', methods: ['GET'])]
    public function search(Request $request, #[CurrentUser] Etudiant $me): JsonResponse
    {
        $myRoles = $this->memberships->rolesByGroupFor($me);
        $groupIds = array_keys($myRoles);
        if ($request->query->getInt('groupe') > 0) {
            $groupIds = array_values(array_intersect($groupIds, [$request->query->getInt('groupe')]));
        }

        return $this->listResponse($request, $me, $myRoles, $groupIds);
    }

    /** GET /api/groupes/{id}/ressources — same filters, for one group (members only). */
    #[Route('/api/groupes/{id}/ressources', name: 'api_group_ressources', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function listForGroup(int $id, Request $request, #[CurrentUser] Etudiant $me, GroupRepository $groups): JsonResponse
    {
        $group = $this->memberGroup($id, $groups);

        return $this->listResponse($request, $me, $this->memberships->rolesByGroupFor($me), [$group->getId()]);
    }

    /**
     * POST /api/groupes/{id}/ressources (multipart/form-data)
     *   titre, description, type=DOCUMENT + fichier   |   type=LIEN + url,   tags[]
     */
    #[Route('/api/groupes/{id}/ressources', name: 'api_group_ressources_create', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function create(
        int $id,
        #[MapRequestPayload] RessourceRequest $data,
        Request $request,
        #[CurrentUser] Etudiant $me,
        GroupRepository $groups,
        RessourceFileStorage $storage,
    ): JsonResponse {
        $group = $this->memberGroup($id, $groups);

        $ressource = (new Ressource($group, $me, $data->type, $data->titre))
            ->setDescription($data->description)
            ->setTags($data->tags);

        if ($data->type === TypeRessource::DOCUMENT) {
            $file = $request->files->get('fichier');
            if (($error = $storage->validate($file)) !== null) {
                return $this->violation('fichier', $error);
            }
            $stored = $storage->store($file);
            $ressource->setFichier($stored['nom'], $stored['chemin'], $stored['mime'], $stored['taille']);
        } else {
            $ressource->setUrl($data->url);
        }

        try {
            $this->em->persist($ressource);
            $this->em->flush();
        } catch (\Throwable $e) {
            $storage->delete($ressource->getCheminFichier()); // no orphan file
            throw $e;
        }
        $this->assistant->index($ressource);

        $this->notifier->notify(
            array_map(fn ($m) => $m->getEtudiant(), $this->memberships->findMembersOf($group)),
            TypeNotification::RESSOURCE_NOUVELLE,
            $me,
            \sprintf('%s a partagé « %s » dans « %s ».', $me->getPrenom(), $ressource->getTitre(), $group->getNom()),
            '/ressources/' . $ressource->getId(),
        );

        return $this->json($this->presenter->detail($ressource, $me, $this->memberships->rolesByGroupFor($me), []), Response::HTTP_CREATED);
    }

    #[Route('/api/ressources/{id}', name: 'api_ressource_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(int $id, #[CurrentUser] Etudiant $me): JsonResponse
    {
        $ressource = $this->find($id, RessourceVoter::VIEW);

        return $this->json($this->detail($ressource, $me));
    }

    /** DELETE /api/ressources/{id} — author or group administrator. The file is deleted too. */
    #[Route('/api/ressources/{id}', name: 'api_ressource_delete', requirements: ['id' => '\d+'], methods: ['DELETE'])]
    public function delete(int $id, RessourceFileStorage $storage): Response
    {
        $ressource = $this->find($id, RessourceVoter::DELETE, "Seul l'auteur ou l'administrateur du groupe peut supprimer cette ressource.");
        $file = $ressource->getCheminFichier();

        $this->em->remove($ressource);
        $this->em->flush();
        $storage->delete($file);
        $this->assistant->remove([$id]);

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    /**
     * GET /api/ressources/{id}/telecharger — the file, as an attachment, members only.
     * Content-Type comes from the validated extension, never from the uploader; "nosniff" stops
     * the browser from guessing (and executing) anything else.
     */
    #[Route('/api/ressources/{id}/telecharger', name: 'api_ressource_download', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function download(int $id, RessourceFileStorage $storage): Response
    {
        $ressource = $this->find($id, RessourceVoter::VIEW);
        if ($ressource->getType() !== TypeRessource::DOCUMENT || !is_file($path = $storage->absolutePath((string) $ressource->getCheminFichier()))) {
            throw $this->createNotFoundException('Fichier introuvable.');
        }

        $response = new BinaryFileResponse($path);
        $response->headers->set('Content-Type', (string) $ressource->getMimeType());
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->setContentDisposition(
            ResponseHeaderBag::DISPOSITION_ATTACHMENT,
            (string) $ressource->getNomFichier(),
            'ressource-' . $ressource->getId() . '.' . pathinfo((string) $ressource->getNomFichier(), \PATHINFO_EXTENSION),
        );

        return $response;
    }

    /** POST /api/ressources/{id}/like — idempotent (liking twice keeps one like). */
    #[Route('/api/ressources/{id}/like', name: 'api_ressource_like', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function like(int $id, #[CurrentUser] Etudiant $me): JsonResponse
    {
        $ressource = $this->find($id, RessourceVoter::VIEW);

        if ($this->ressources->findLike($ressource, $me) === null) {
            try {
                $this->em->persist(new Like($me, $ressource));
                $this->em->flush();
                if ($ressource->getAuteur() !== null) {
                    $titre = $ressource->getTitre();
                    $this->notifier->notify(
                        [$ressource->getAuteur()],
                        TypeNotification::RESSOURCE_LIKE,
                        $me,
                        fn (int $n) => \sprintf('%s %s « %s ».', Notifier::andOthers($me, $n), $n > 1 ? 'aiment' : 'aime', $titre),
                        '/ressources/' . $ressource->getId(),
                        'likes:' . $ressource->getId(),
                    );
                }
            } catch (UniqueConstraintViolationException) {
                // Double click: the other request already created it (UNIQUE constraint).
            }
        }

        return $this->likeState($ressource, true);
    }

    /** DELETE /api/ressources/{id}/like */
    #[Route('/api/ressources/{id}/like', name: 'api_ressource_unlike', requirements: ['id' => '\d+'], methods: ['DELETE'])]
    public function unlike(int $id, #[CurrentUser] Etudiant $me): JsonResponse
    {
        $ressource = $this->find($id, RessourceVoter::VIEW);

        if (($like = $this->ressources->findLike($ressource, $me)) !== null) {
            $ressource->getLikes()->removeElement($like);
            $this->em->remove($like);
            $this->em->flush();
        }

        return $this->likeState($ressource, false);
    }

    /** POST /api/ressources/{id}/commentaires {contenu} */
    #[Route('/api/ressources/{id}/commentaires', name: 'api_ressource_comment', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function comment(int $id, #[MapRequestPayload] CommentaireRequest $data, #[CurrentUser] Etudiant $me): JsonResponse
    {
        $ressource = $this->find($id, RessourceVoter::VIEW);

        $commentaire = new Commentaire($ressource, $me, $data->contenu);
        $this->em->persist($commentaire);
        $this->em->flush();

        if ($ressource->getAuteur() !== null) {
            $titre = $ressource->getTitre();
            $this->notifier->notify(
                [$ressource->getAuteur()],
                TypeNotification::RESSOURCE_COMMENTAIRE,
                $me,
                fn (int $n) => $n === 1
                    ? \sprintf('%s a commenté « %s » : %s', $me->getPrenom(), $titre, Notifier::excerpt($data->contenu, 60))
                    : \sprintf('%d nouveaux commentaires sur « %s » (dernier : %s)', $n, $titre, $me->getPrenom()),
                '/ressources/' . $ressource->getId(),
                'commentaires:' . $ressource->getId(),
            );
        }

        $isAdmin = $this->memberships->findOneFor($ressource->getGroupe(), $me)?->isAdmin() ?? false;

        return $this->json($this->presenter->comment($commentaire, $me, $isAdmin), Response::HTTP_CREATED);
    }

    /** DELETE /api/commentaires/{id} — author of the comment or group administrator. */
    #[Route('/api/commentaires/{id}', name: 'api_comment_delete', requirements: ['id' => '\d+'], methods: ['DELETE'])]
    public function deleteComment(int $id): Response
    {
        $commentaire = $this->em->find(Commentaire::class, $id) ?? throw $this->createNotFoundException('Commentaire introuvable.');
        $this->denyAccessUnlessGranted(RessourceVoter::DELETE_COMMENT, $commentaire, "Seul l'auteur ou l'administrateur du groupe peut supprimer ce commentaire.");

        $this->em->remove($commentaire);
        $this->em->flush();

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    // ---------------------------------------------------------------------

    private function listResponse(Request $request, Etudiant $me, array $myRoles, array $groupIds): JsonResponse
    {
        $page = max(1, $request->query->getInt('page', 1));
        $limit = min(50, max(1, $request->query->getInt('limit', 10)));

        $result = $this->ressources->search(
            $groupIds,
            (string) $request->query->get('q', ''),
            $request->query->get('tag'),
            TypeRessource::tryFrom((string) $request->query->get('type', '')),
            $page,
            $limit,
        );
        $liked = $this->ressources->likedBy($me, $result['items']);

        return $this->json([
            'items' => array_map(fn (Ressource $r) => $this->presenter->summary($r, $me, $myRoles, $liked), $result['items']),
            'total' => $result['total'],
            'page' => $page,
            'pages' => max(1, (int) ceil($result['total'] / $limit)),
        ]);
    }

    private function detail(Ressource $r, Etudiant $me): array
    {
        return $this->presenter->detail($r, $me, $this->memberships->rolesByGroupFor($me), $this->ressources->likedBy($me, [$r]));
    }

    private function likeState(Ressource $r, bool $liked): JsonResponse
    {
        $this->em->refresh($r);

        return $this->json(['likes' => $r->getNombreLikes(), 'aimeParMoi' => $liked]);
    }

    private function find(int $id, string $attribute, string $message = 'Ressource réservée aux membres du groupe.'): Ressource
    {
        $ressource = $this->ressources->find($id) ?? throw $this->createNotFoundException('Ressource introuvable.');
        $this->denyAccessUnlessGranted($attribute, $ressource, $message);

        return $ressource;
    }

    private function memberGroup(int $id, GroupRepository $groups): Group
    {
        $group = $groups->find($id) ?? throw $this->createNotFoundException('Groupe introuvable.');
        $this->denyAccessUnlessGranted(GroupVoter::MEMBER, $group, 'Les ressources sont réservées aux membres du groupe.');

        return $group;
    }

    private function violation(string $field, string $message): JsonResponse
    {
        return $this->json(
            ['code' => 422, 'message' => 'Données invalides.', 'violations' => [['propertyPath' => $field, 'title' => $message]]],
            Response::HTTP_UNPROCESSABLE_ENTITY,
        );
    }
}
