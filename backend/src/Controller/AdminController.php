<?php

namespace App\Controller;

use App\Entity\Commentaire;
use App\Entity\Etudiant;
use App\Entity\Evenement;
use App\Entity\Group;
use App\Entity\GoogleCalendarLink;
use App\Entity\Membership;
use App\Entity\Message;
use App\Entity\Notification;
use App\Entity\Participation;
use App\Entity\Ressource;
use App\Enum\Filiere;
use App\Enum\TypeNotification;
use App\Enum\TypeRessource;
use App\Repository\EtudiantRepository;
use App\Repository\MembershipRepository;
use App\Service\AccountDeletion;
use App\Service\Google\GoogleCalendarSync;
use App\Service\GroupDeletion;
use App\Service\GroupPresenter;
use App\Service\Notifier;
use App\Service\RealtimePublisher;
use App\Service\Assistant\AssistantClient;
use App\Service\RessourceFileStorage;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Administration of the whole platform. ROLE_ADMIN only: access_control ^/api/admin, and
 * #[IsGranted] below in case a route is ever moved to another address (403 otherwise).
 *
 *  - statistics;
 *  - students: list (with email), details, suspend / reactivate, administrator role, delete;
 *  - moderation: groups, resources, events, chat messages, comments;
 *  - announcements to every student (notification that can't be turned off).
 * An administrator can never suspend, demote or delete their own account (409).
 */
#[Route('/api/admin')]
#[IsGranted('ROLE_ADMIN')]
class AdminController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly EtudiantRepository $etudiants,
        private readonly MembershipRepository $memberships,
    ) {
    }

    // =====================================================================
    // Statistics
    // =====================================================================

    /** GET /api/admin/stats */
    #[Route('/stats', name: 'api_admin_stats', methods: ['GET'])]
    public function stats(): JsonResponse
    {
        $count = fn (string $class, string $where = '', array $params = []) => (int) $this->em->createQuery("SELECT COUNT(x.id) FROM $class x" . ($where ? " WHERE $where" : ''))->setParameters($params)->getSingleScalarResult();
        $now = new \DateTimeImmutable();

        // Sign-ups per day over the last 14 days (oldest first, days without sign-up included).
        $since = $now->modify('-13 days')->setTime(0, 0);
        $days = [];
        for ($d = $since; $d <= $now; $d = $d->modify('+1 day')) {
            $days[$d->format('Y-m-d')] = 0;
        }
        $dates = $this->em->createQuery(\sprintf('SELECT e.createdAt FROM %s e WHERE e.createdAt >= :since', Etudiant::class))->setParameter('since', $since)->getSingleColumnResult();
        foreach ($dates as $date) {
            $key = ($date instanceof \DateTimeInterface ? $date : new \DateTimeImmutable($date))->format('Y-m-d');
            if (isset($days[$key])) {
                ++$days[$key];
            }
        }

        $parFiliere = array_fill_keys(array_map(fn (Filiere $f) => $f->value, Filiere::cases()), 0);
        foreach ($this->em->createQuery(\sprintf('SELECT e.filiere AS f, COUNT(e.id) AS n FROM %s e GROUP BY e.filiere', Etudiant::class))->getArrayResult() as $row) {
            $parFiliere[$row['f'] instanceof Filiere ? $row['f']->value : $row['f']] = (int) $row['n'];
        }

        $storage = (int) $this->em->createQuery(\sprintf('SELECT COALESCE(SUM(r.taille), 0) FROM %s r', Ressource::class))->getSingleScalarResult();

        return $this->json([
            'totaux' => [
                'etudiants' => $count(Etudiant::class),
                'suspendus' => $count(Etudiant::class, 'x.suspenduLe IS NOT NULL'),
                'admins' => $count(Etudiant::class, 'x.roles LIKE :admin', ['admin' => '%ROLE_ADMIN%']),
                'groupes' => $count(Group::class),
                'ressources' => $count(Ressource::class),
                'messages' => $count(Message::class),
                'commentaires' => $count(Commentaire::class),
                'evenements' => $count(Evenement::class),
                'evenementsAVenir' => $count(Evenement::class, 'x.fin > :now', ['now' => $now]),
                'participations' => $count(Participation::class),
                'notifications' => $count(Notification::class),
                'googleConnectes' => $count(GoogleCalendarLink::class),
            ],
            'nouveaux7j' => $count(Etudiant::class, 'x.createdAt >= :d', ['d' => $now->modify('-7 days')]),
            'messages7j' => $count(Message::class, 'x.createdAt >= :d', ['d' => $now->modify('-7 days')]),
            'stockageRessources' => $storage,
            'inscriptionsParJour' => array_map(fn ($day, $n) => ['jour' => $day, 'n' => $n], array_keys($days), array_values($days)),
            'parFiliere' => $parFiliere,
            'derniersEtudiants' => array_map($this->studentRow(...), $this->etudiants->findBy([], ['id' => 'DESC'], 5)),
        ]);
    }

    // =====================================================================
    // Students
    // =====================================================================

    /** GET /api/admin/etudiants?q=&filiere=DSI&statut=actifs|suspendus|admins&page=1&limit=20 */
    #[Route('/etudiants', name: 'api_admin_students', methods: ['GET'])]
    public function students(Request $request): JsonResponse
    {
        $qb = $this->em->createQueryBuilder()->select('e')->from(Etudiant::class, 'e')->orderBy('e.id', 'DESC');
        $this->keyword($qb, (string) $request->query->get('q', ''), ['e.prenom', 'e.nom', 'e.email', 'e.competences']);
        if (($filiere = Filiere::tryFrom((string) $request->query->get('filiere', ''))) !== null) {
            $qb->andWhere('e.filiere = :filiere')->setParameter('filiere', $filiere);
        }
        match ($request->query->get('statut')) {
            'actifs' => $qb->andWhere('e.suspenduLe IS NULL'),
            'suspendus' => $qb->andWhere('e.suspenduLe IS NOT NULL'),
            'admins' => $qb->andWhere('e.roles LIKE :admin')->setParameter('admin', '%ROLE_ADMIN%'),
            default => null,
        };

        return $this->page($qb, $request, function (array $items) {
            $groups = $this->groupCounts($items);

            return array_map(fn (Etudiant $e) => $this->studentRow($e) + ['groupes' => $groups[$e->getId()] ?? 0], $items);
        });
    }

    /** GET /api/admin/etudiants/{id} — profile, groups, activity counters. */
    #[Route('/etudiants/{id}', name: 'api_admin_student', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function student(int $id): JsonResponse
    {
        $e = $this->findStudent($id);
        $count = fn (string $class, string $field) => (int) $this->em->createQuery("SELECT COUNT(x.id) FROM $class x WHERE x.$field = :e")->setParameter('e', $e)->getSingleScalarResult();

        return $this->json($this->studentRow($e) + [
            'biographie' => $e->getBiographie(),
            'competences' => $e->getCompetences(),
            'groupesListe' => array_map(fn (Membership $m) => [
                'id' => $m->getGroupe()->getId(),
                'nom' => $m->getGroupe()->getNom(),
                'role' => $m->getRole()->value,
            ], $this->memberships->findBy(['etudiant' => $e], ['id' => 'ASC'])),
            'activite' => [
                'messages' => $count(Message::class, 'auteur'),
                'ressources' => $count(Ressource::class, 'auteur'),
                'commentaires' => $count(Commentaire::class, 'auteur'),
                'evenementsOrganises' => $count(Evenement::class, 'createur'),
                'participations' => $count(Participation::class, 'etudiant'),
            ],
            'googleConnecte' => $count(GoogleCalendarLink::class, 'etudiant') > 0,
        ]);
    }

    /** POST /api/admin/etudiants/{id}/suspendre — can no longer log in; current token refused at once. */
    #[Route('/etudiants/{id}/suspendre', name: 'api_admin_student_suspend', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function suspend(int $id, #[CurrentUser] Etudiant $me): JsonResponse
    {
        $e = $this->findStudent($id);
        if ($e->getId() === $me->getId()) {
            return $this->conflict('Vous ne pouvez pas suspendre votre propre compte.');
        }
        $e->suspendre();
        $this->em->flush();

        return $this->json($this->studentRow($e));
    }

    /** POST /api/admin/etudiants/{id}/reactiver */
    #[Route('/etudiants/{id}/reactiver', name: 'api_admin_student_reactivate', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function reactivate(int $id): JsonResponse
    {
        $e = $this->findStudent($id);
        $e->reactiver();
        $this->em->flush();

        return $this->json($this->studentRow($e));
    }

    /** PUT /api/admin/etudiants/{id}/role {"admin": true|false} */
    #[Route('/etudiants/{id}/role', name: 'api_admin_student_role', requirements: ['id' => '\d+'], methods: ['PUT'])]
    public function role(int $id, Request $request, #[CurrentUser] Etudiant $me): JsonResponse
    {
        $e = $this->findStudent($id);
        $admin = json_decode($request->getContent(), true)['admin'] ?? null;
        if (!\is_bool($admin)) {
            return $this->violation('admin', 'Indiquez true ou false.');
        }
        if (!$admin && $e->getId() === $me->getId()) {
            return $this->conflict('Vous ne pouvez pas retirer votre propre rôle d’administrateur.');
        }
        $e->setAdmin($admin);
        $this->em->flush();

        return $this->json($this->studentRow($e));
    }

    /** DELETE /api/admin/etudiants/{id} — see AccountDeletion for what happens to their groups. */
    #[Route('/etudiants/{id}', name: 'api_admin_student_delete', requirements: ['id' => '\d+'], methods: ['DELETE'])]
    public function deleteStudent(int $id, #[CurrentUser] Etudiant $me, AccountDeletion $deletion): JsonResponse
    {
        $e = $this->findStudent($id);
        if ($e->getId() === $me->getId()) {
            return $this->conflict('Vous ne pouvez pas supprimer votre propre compte.');
        }

        return $this->json($deletion->delete($e, $me));
    }

    // =====================================================================
    // Moderation
    // =====================================================================

    /** GET /api/admin/groupes?q=&page= */
    #[Route('/groupes', name: 'api_admin_groups', methods: ['GET'])]
    public function groups(Request $request, GroupPresenter $presenter): JsonResponse
    {
        $qb = $this->em->createQueryBuilder()->select('g')->from(Group::class, 'g')->orderBy('g.id', 'DESC');
        $this->keyword($qb, (string) $request->query->get('q', ''), ['g.nom', 'g.description', 'g.tags']);

        return $this->page($qb, $request, fn (array $items) => array_map(fn (Group $g) => $presenter->summary($g) + [
            'ressources' => (int) $this->em->createQuery(\sprintf('SELECT COUNT(r.id) FROM %s r WHERE r.groupe = :g', Ressource::class))->setParameter('g', $g)->getSingleScalarResult(),
            'messages' => (int) $this->em->createQuery(\sprintf('SELECT COUNT(m.id) FROM %s m WHERE m.groupe = :g', Message::class))->setParameter('g', $g)->getSingleScalarResult(),
        ], $items));
    }

    /** DELETE /api/admin/groupes/{id} */
    #[Route('/groupes/{id}', name: 'api_admin_group_delete', requirements: ['id' => '\d+'], methods: ['DELETE'])]
    public function deleteGroup(int $id, #[CurrentUser] Etudiant $me, GroupDeletion $deletion): Response
    {
        $group = $this->em->find(Group::class, $id) ?? throw $this->createNotFoundException('Groupe introuvable.');
        $deletion->delete($group, $me, \sprintf('Le groupe « %s » a été supprimé par l’administration de StudyConnect.', $group->getNom()));

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    /** GET /api/admin/ressources?q=&page= */
    #[Route('/ressources', name: 'api_admin_ressources', methods: ['GET'])]
    public function ressources(Request $request): JsonResponse
    {
        $qb = $this->em->createQueryBuilder()->select('r', 'g', 'a')->from(Ressource::class, 'r')->join('r.groupe', 'g')->leftJoin('r.auteur', 'a')->orderBy('r.id', 'DESC');
        $this->keyword($qb, (string) $request->query->get('q', ''), ['r.titre', 'r.description', 'r.tags', 'g.nom']);

        return $this->page($qb, $request, fn (array $items) => array_map(fn (Ressource $r) => [
            'id' => $r->getId(),
            'titre' => $r->getTitre(),
            'type' => $r->getType()->value,
            'url' => $r->getUrl(),
            'fichier' => $r->getType() === TypeRessource::DOCUMENT ? ['nom' => $r->getNomFichier(), 'extension' => strtolower(pathinfo((string) $r->getNomFichier(), \PATHINFO_EXTENSION)), 'taille' => $r->getTaille()] : null,
            'groupe' => ['id' => $r->getGroupe()->getId(), 'nom' => $r->getGroupe()->getNom()],
            'auteur' => $this->publicStudent($r->getAuteur()),
            'likes' => $r->getNombreLikes(),
            'commentaires' => $r->getNombreCommentaires(),
            'createdAt' => $r->getCreatedAt()->format(\DATE_ATOM),
        ], $items));
    }

    /** DELETE /api/admin/ressources/{id} — the file is deleted from the disk too. */
    #[Route('/ressources/{id}', name: 'api_admin_ressource_delete', requirements: ['id' => '\d+'], methods: ['DELETE'])]
    public function deleteRessource(int $id, RessourceFileStorage $storage, AssistantClient $assistant): Response
    {
        $r = $this->em->find(Ressource::class, $id) ?? throw $this->createNotFoundException('Ressource introuvable.');
        $file = $r->getCheminFichier();
        $this->em->remove($r);
        $this->em->flush();
        $storage->delete($file);
        $assistant->remove([$id]);

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    /** GET /api/admin/evenements?q=&periode=a_venir|passes&page= */
    #[Route('/evenements', name: 'api_admin_events', methods: ['GET'])]
    public function events(Request $request): JsonResponse
    {
        $qb = $this->em->createQueryBuilder()->select('e', 'g', 'c')->from(Evenement::class, 'e')->leftJoin('e.groupe', 'g')->leftJoin('e.createur', 'c')->orderBy('e.debut', 'DESC');
        $this->keyword($qb, (string) $request->query->get('q', ''), ['e.titre', 'e.description', 'e.lieu']);
        match ($request->query->get('periode')) {
            'a_venir' => $qb->andWhere('e.fin > :now')->setParameter('now', new \DateTimeImmutable()),
            'passes' => $qb->andWhere('e.fin <= :now')->setParameter('now', new \DateTimeImmutable()),
            default => null,
        };

        return $this->page($qb, $request, fn (array $items) => array_map(fn (Evenement $e) => [
            'id' => $e->getId(),
            'titre' => $e->getTitre(),
            'type' => $e->getType()->value,
            'debut' => $e->getDebut()->format(\DATE_ATOM),
            'fin' => $e->getFin()->format(\DATE_ATOM),
            'lieu' => $e->getLieu(),
            'capacite' => $e->getCapacite(),
            'participants' => $e->getNombreParticipants(),
            'groupe' => $e->getGroupe() ? ['id' => $e->getGroupe()->getId(), 'nom' => $e->getGroupe()->getNom()] : null,
            'createur' => $this->publicStudent($e->getCreateur()),
            'termine' => $e->isTermine(),
        ], $items));
    }

    /** DELETE /api/admin/evenements/{id} — participants notified, removed from their Google Agenda. */
    #[Route('/evenements/{id}', name: 'api_admin_event_delete', requirements: ['id' => '\d+'], methods: ['DELETE'])]
    public function deleteEvent(int $id, #[CurrentUser] Etudiant $me, GoogleCalendarSync $google, Notifier $notifier): Response
    {
        $e = $this->em->find(Evenement::class, $id) ?? throw $this->createNotFoundException('Événement introuvable.');
        if (!$e->isTermine()) {
            $notifier->notify(
                array_map(fn (Participation $p) => $p->getEtudiant(), $e->getParticipations()->toArray()),
                TypeNotification::EVENEMENT_ANNULE,
                $me,
                \sprintf('« %s » (%s) a été annulé par l’administration.', $e->getTitre(), $notifier->dateLabel($e->getDebut())),
                '/evenements',
            );
        }
        $google->removeEverywhere($e);
        $this->em->remove($e);
        $this->em->flush();

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    /** GET /api/admin/messages?q=&groupe=7&page= — newest first. */
    #[Route('/messages', name: 'api_admin_messages', methods: ['GET'])]
    public function messages(Request $request): JsonResponse
    {
        $qb = $this->em->createQueryBuilder()->select('m', 'g', 'a')->from(Message::class, 'm')->join('m.groupe', 'g')->leftJoin('m.auteur', 'a')->orderBy('m.id', 'DESC');
        $this->keyword($qb, (string) $request->query->get('q', ''), ['m.contenu']);
        if ($request->query->getInt('groupe') > 0) {
            $qb->andWhere('m.groupe = :g')->setParameter('g', $request->query->getInt('groupe'));
        }

        return $this->page($qb, $request, fn (array $items) => array_map(fn (Message $m) => [
            'id' => $m->getId(),
            'contenu' => $m->getContenu(),
            'createdAt' => $m->getCreatedAt()->format(\DATE_ATOM),
            'groupe' => ['id' => $m->getGroupe()->getId(), 'nom' => $m->getGroupe()->getNom()],
            'auteur' => $this->publicStudent($m->getAuteur()),
        ], $items));
    }

    /** DELETE /api/admin/messages/{id} — also removed live from the open chats. */
    #[Route('/messages/{id}', name: 'api_admin_message_delete', requirements: ['id' => '\d+'], methods: ['DELETE'])]
    public function deleteMessage(int $id, RealtimePublisher $realtime): Response
    {
        $m = $this->em->find(Message::class, $id) ?? throw $this->createNotFoundException('Message introuvable.');
        $groupId = $m->getGroupe()->getId();
        $this->em->remove($m);
        $this->em->flush();
        $realtime->publish(RealtimePublisher::groupTopic($groupId), ['type' => 'message-supprime', 'id' => $id]);

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    /** GET /api/admin/commentaires?q=&page= */
    #[Route('/commentaires', name: 'api_admin_comments', methods: ['GET'])]
    public function comments(Request $request): JsonResponse
    {
        $qb = $this->em->createQueryBuilder()->select('c', 'r', 'a')->from(Commentaire::class, 'c')->join('c.ressource', 'r')->leftJoin('c.auteur', 'a')->orderBy('c.id', 'DESC');
        $this->keyword($qb, (string) $request->query->get('q', ''), ['c.contenu', 'r.titre']);

        return $this->page($qb, $request, fn (array $items) => array_map(fn (Commentaire $c) => [
            'id' => $c->getId(),
            'contenu' => $c->getContenu(),
            'createdAt' => $c->getCreatedAt()->format(\DATE_ATOM),
            'ressource' => ['id' => $c->getRessource()->getId(), 'titre' => $c->getRessource()->getTitre()],
            'auteur' => $this->publicStudent($c->getAuteur()),
        ], $items));
    }

    /** DELETE /api/admin/commentaires/{id} */
    #[Route('/commentaires/{id}', name: 'api_admin_comment_delete', requirements: ['id' => '\d+'], methods: ['DELETE'])]
    public function deleteComment(int $id): Response
    {
        $c = $this->em->find(Commentaire::class, $id) ?? throw $this->createNotFoundException('Commentaire introuvable.');
        $this->em->remove($c);
        $this->em->flush();

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    // =====================================================================
    // Announcements
    // =====================================================================

    /** POST /api/admin/annonces {"texte": "...", "lien": "/evenements"} → notification to every active student. */
    #[Route('/annonces', name: 'api_admin_announce', methods: ['POST'])]
    public function announce(Request $request, #[CurrentUser] Etudiant $me, Notifier $notifier): JsonResponse
    {
        $data = json_decode($request->getContent(), true) ?? [];
        $texte = trim(preg_replace('/\s+/u', ' ', (string) ($data['texte'] ?? '')) ?? '');
        $lien = trim((string) ($data['lien'] ?? '')) ?: '/accueil';

        if (mb_strlen($texte) < 5 || mb_strlen($texte) > 240) {
            return $this->violation('texte', 'L’annonce doit contenir entre 5 et 240 caractères.');
        }
        // Only a page of the app (never an external address: no phishing through announcements).
        if (!preg_match('#^/[a-z0-9/_\-?=&%]*$#i', $lien) || str_starts_with($lien, '//')) {
            return $this->violation('lien', 'Le lien doit être une page de l’application, par exemple /evenements.');
        }

        $recipients = $this->em->createQuery(\sprintf('SELECT e FROM %s e WHERE e.suspenduLe IS NULL', Etudiant::class))->toIterable();
        $sent = \count($notifier->notify($recipients, TypeNotification::ANNONCE, $me, 'Annonce : ' . $texte, $lien));

        return $this->json(['envoyees' => $sent], Response::HTTP_CREATED);
    }

    // =====================================================================

    private function studentRow(Etudiant $e): array
    {
        return [
            'id' => $e->getId(),
            'prenom' => $e->getPrenom(),
            'nom' => $e->getNom(),
            'email' => $e->getEmail(), // visible to administrators only
            'photo' => $e->getPhoto(),
            'filiere' => $e->getFiliere()->value,
            'annee' => $e->getAnnee()->value,
            'createdAt' => $e->getCreatedAt()->format(\DATE_ATOM),
            'estAdmin' => $e->isAdmin(),
            'suspendu' => $e->isSuspendu(),
            'suspenduLe' => $e->getSuspenduLe()?->format(\DATE_ATOM),
        ];
    }

    private function publicStudent(?Etudiant $e): ?array
    {
        return $e === null ? null : ['id' => $e->getId(), 'prenom' => $e->getPrenom(), 'nom' => $e->getNom(), 'photo' => $e->getPhoto()];
    }

    /** @param Etudiant[] $items @return array<int, int> number of groups per student */
    private function groupCounts(array $items): array
    {
        if ($items === []) {
            return [];
        }
        $rows = $this->em->createQuery(\sprintf('SELECT IDENTITY(m.etudiant) AS id, COUNT(m.id) AS n FROM %s m WHERE m.etudiant IN (:items) GROUP BY m.etudiant', Membership::class))
            ->setParameter('items', $items)->getArrayResult();

        return array_column(array_map(fn ($r) => [(int) $r['id'], (int) $r['n']], $rows), 1, 0);
    }

    private function findStudent(int $id): Etudiant
    {
        return $this->etudiants->find($id) ?? throw $this->createNotFoundException('Étudiant introuvable.');
    }

    /** Every word must match one of the fields (case-insensitive, LIKE wildcards escaped). */
    private function keyword(QueryBuilder $qb, string $query, array $fields): void
    {
        foreach (EtudiantRepository::words($query) as $i => $word) {
            $qb->andWhere(implode(' OR ', array_map(fn ($f) => "LOWER($f) LIKE :kw$i", $fields)))
                ->setParameter("kw$i", '%' . addcslashes($word, '%_\\') . '%');
        }
    }

    /** @param callable(array): array $present */
    private function page(QueryBuilder $qb, Request $request, callable $present): JsonResponse
    {
        $page = max(1, $request->query->getInt('page', 1));
        $limit = min(100, max(1, $request->query->getInt('limit', 20)));
        $paginator = new Paginator($qb->setFirstResult(($page - 1) * $limit)->setMaxResults($limit), fetchJoinCollection: false);
        $total = \count($paginator);

        return $this->json([
            'items' => $present(iterator_to_array($paginator)),
            'total' => $total,
            'page' => $page,
            'pages' => max(1, (int) ceil($total / $limit)),
        ]);
    }

    private function conflict(string $message): JsonResponse
    {
        return $this->json(['code' => 409, 'message' => $message], Response::HTTP_CONFLICT);
    }

    private function violation(string $field, string $message): JsonResponse
    {
        return $this->json(['code' => 422, 'message' => 'Données invalides.', 'violations' => [['propertyPath' => $field, 'title' => $message]]], Response::HTTP_UNPROCESSABLE_ENTITY);
    }
}
