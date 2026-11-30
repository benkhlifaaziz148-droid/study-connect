<?php

namespace App\Controller;

use App\Dto\EvenementRequest;
use App\Entity\Etudiant;
use App\Entity\Evenement;
use App\Entity\Participation;
use App\Repository\EvenementRepository;
use App\Repository\GroupRepository;
use App\Repository\MembershipRepository;
use App\Repository\ParticipationRepository;
use App\Security\Voter\EvenementVoter;
use App\Security\Voter\GroupVoter;
use App\Service\EvenementPresenter;
use App\Service\Notifier;
use App\Enum\TypeNotification;
use App\Service\Google\GoogleCalendarSync;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Module 6 – Événements. Public events (no group) are visible to every student,
 * group events to the members only (EvenementVoter). Participants' Google Agenda is kept
 * in step by GoogleCalendarSync (never blocking: a Google error does not fail the request).
 */
class EvenementController extends AbstractController
{
    public function __construct(
        private readonly EvenementRepository $evenements,
        private readonly ParticipationRepository $participations,
        private readonly MembershipRepository $memberships,
        private readonly EvenementPresenter $presenter,
        private readonly GoogleCalendarSync $google,
        private readonly EntityManagerInterface $em,
        private readonly Notifier $notifier,
    ) {
    }

    /**
     * GET /api/evenements?du=2026-12-01&au=2027-01-01&groupe=7|public&mes=1&limit=50
     *  - without du/au: events not finished yet, soonest first
     *  - du/au (YYYY-MM-DD or ISO 8601): events overlapping the period (calendar view, 62 days max)
     */
    #[Route('/api/evenements', name: 'api_evenements_list', methods: ['GET'])]
    public function list(Request $request, #[CurrentUser] Etudiant $me): JsonResponse
    {
        $du = $this->dateParam($request->query->get('du'));
        $au = $this->dateParam($request->query->get('au'));
        if (($du === null) !== ($au === null) || ($du !== null && ($au <= $du || $au > $du->modify('+62 days')))) {
            return $this->violation('au', 'Période invalide : indiquez « du » et « au » (62 jours maximum).');
        }

        $groupe = $request->query->get('groupe');
        $groupe = $groupe === 'public' ? 'public' : ((int) $groupe > 0 ? (int) $groupe : null);
        $myRoles = $this->memberships->rolesByGroupFor($me);

        $items = $this->evenements->visibleFor(
            $me,
            array_keys($myRoles),
            $du,
            $au,
            $groupe,
            $request->query->getBoolean('mes'),
            min(200, max(1, $request->query->getInt('limit', 50))),
        );
        $counts = $this->participations->countsFor($items);
        $mine = $this->participations->mineAmong($me, $items);

        return $this->json([
            'items' => array_map(fn (Evenement $e) => $this->presenter->summary($e, $me, $myRoles, $counts, $mine), $items),
        ]);
    }

    /** POST /api/evenements — the organizer takes part automatically (and gets it in Google Agenda). */
    #[Route('/api/evenements', name: 'api_evenements_create', methods: ['POST'])]
    public function create(#[MapRequestPayload] EvenementRequest $data, #[CurrentUser] Etudiant $me, GroupRepository $groups): JsonResponse
    {
        $groupe = null;
        if ($data->groupeId !== null) {
            $groupe = $groups->find($data->groupeId);
            if ($groupe === null || !$this->isGranted(GroupVoter::MEMBER, $groupe)) {
                return $this->violation('groupeId', 'Vous ne pouvez créer un événement que dans un de vos groupes.');
            }
        }
        if ($data->debut < new \DateTimeImmutable('-5 minutes')) {
            return $this->violation('debut', 'La date de début est déjà passée.');
        }

        $evenement = (new Evenement($groupe, $me, $data->type, $data->titre, $data->debut, $data->fin))
            ->setDescription($data->description)
            ->setLieu($data->lieu)
            ->setLienVisio($data->lienVisio)
            ->setCapacite($data->capacite);
        $participation = new Participation($me, $evenement);

        $this->em->persist($evenement);
        $this->em->persist($participation);
        $this->em->flush();

        $sync = $this->google->add($participation);

        // Group event: tell the other members (public events notify nobody: it would reach every student).
        if ($groupe !== null) {
            $this->notifier->notify(
                array_map(fn ($m) => $m->getEtudiant(), $this->memberships->findMembersOf($groupe)),
                TypeNotification::EVENEMENT_NOUVEAU,
                $me,
                \sprintf('%s propose « %s » le %s dans « %s ».', $me->getPrenom(), $evenement->getTitre(), $this->notifier->dateLabel($evenement->getDebut()), $groupe->getNom()),
                '/evenements/' . $evenement->getId(),
            );
        }

        return $this->json($this->detail($evenement, $me) + ['synchronisation' => $sync], Response::HTTP_CREATED);
    }

    #[Route('/api/evenements/{id}', name: 'api_evenements_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(int $id, #[CurrentUser] Etudiant $me): JsonResponse
    {
        return $this->json($this->detail($this->find($id, EvenementVoter::VIEW), $me));
    }

    /** PUT /api/evenements/{id} — organizer or group admin; updated in every participant's Google Agenda. */
    #[Route('/api/evenements/{id}', name: 'api_evenements_update', requirements: ['id' => '\d+'], methods: ['PUT'])]
    public function update(int $id, #[MapRequestPayload] EvenementRequest $data, #[CurrentUser] Etudiant $me): JsonResponse
    {
        $evenement = $this->find($id, EvenementVoter::EDIT, "Seul l'organisateur ou l'administrateur du groupe peut modifier cet événement.");

        if ($evenement->isTermine()) {
            return $this->json(['code' => 409, 'message' => 'Cet événement est terminé : il ne peut plus être modifié.'], Response::HTTP_CONFLICT);
        }
        if ($data->capacite !== null && $data->capacite < $evenement->getNombreParticipants()) {
            return $this->violation('capacite', \sprintf('%d personnes participent déjà : la capacité ne peut pas être inférieure.', $evenement->getNombreParticipants()));
        }
        if ($data->debut != $evenement->getDebut() && $data->debut < new \DateTimeImmutable('-5 minutes')) {
            return $this->violation('debut', 'La date de début est déjà passée.');
        }

        $evenement->setTitre($data->titre)
            ->setType($data->type)
            ->setDates($data->debut, $data->fin)
            ->setDescription($data->description)
            ->setLieu($data->lieu)
            ->setLienVisio($data->lienVisio)
            ->setCapacite($data->capacite);
        $this->em->flush();

        $this->google->updateEverywhere($evenement);
        $this->notifier->notify(
            $this->participants($evenement),
            TypeNotification::EVENEMENT_MODIFIE,
            $me,
            \sprintf('« %s » a été modifié : %s%s.', $evenement->getTitre(), $this->notifier->dateLabel($evenement->getDebut()), $evenement->getLieu() ? ', ' . $evenement->getLieu() : ''),
            '/evenements/' . $evenement->getId(),
            'modif:' . $evenement->getId(),
        );

        return $this->json($this->detail($evenement, $me));
    }

    /** DELETE /api/evenements/{id} — organizer or group admin; removed from every participant's Google Agenda. */
    #[Route('/api/evenements/{id}', name: 'api_evenements_delete', requirements: ['id' => '\d+'], methods: ['DELETE'])]
    public function delete(int $id, #[CurrentUser] Etudiant $me): Response
    {
        $evenement = $this->find($id, EvenementVoter::DELETE, "Seul l'organisateur ou l'administrateur du groupe peut supprimer cet événement.");

        if (!$evenement->isTermine()) {
            $this->notifier->notify(
                $this->participants($evenement),
                TypeNotification::EVENEMENT_ANNULE,
                $me,
                \sprintf('« %s » (%s) a été annulé.', $evenement->getTitre(), $this->notifier->dateLabel($evenement->getDebut())),
                '/evenements',
            );
        }
        $this->google->removeEverywhere($evenement);
        $this->em->remove($evenement);
        $this->em->flush();

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    /**
     * POST /api/evenements/{id}/participation — "Je participe".
     * Idempotent. 409 if the event is full or finished. The capacity check runs under a row lock,
     * so two students can't take the last seat at the same time.
     */
    #[Route('/api/evenements/{id}/participation', name: 'api_evenements_join', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function join(int $id, #[CurrentUser] Etudiant $me): JsonResponse
    {
        $evenement = $this->find($id, EvenementVoter::VIEW);

        if ($evenement->isTermine()) {
            return $this->json(['code' => 409, 'message' => 'Cet événement est terminé.'], Response::HTTP_CONFLICT);
        }

        $participation = $this->participations->findOneFor($evenement, $me);
        if ($participation === null) {
            try {
                $participation = $this->em->wrapInTransaction(function () use ($evenement, $me) {
                    $this->em->lock($evenement, LockMode::PESSIMISTIC_WRITE);
                    $this->em->refresh($evenement);
                    if ($evenement->isComplet()) {
                        return null;
                    }
                    $p = new Participation($me, $evenement);
                    $this->em->persist($p);
                    $this->em->flush();

                    return $p;
                });
            } catch (UniqueConstraintViolationException) {
                // Double click: the other request registered the student.
                $this->em->clear();
                $evenement = $this->evenements->find($id);
                $participation = $this->participations->findOneFor($evenement, $me);
            }
            if ($participation === null) {
                return $this->json(['code' => 409, 'message' => 'Cet événement est complet.'], Response::HTTP_CONFLICT);
            }
            if ($evenement->getCreateur() !== null) {
                $titre = $evenement->getTitre();
                $this->notifier->notify(
                    [$evenement->getCreateur()],
                    TypeNotification::EVENEMENT_INSCRIPTION,
                    $me,
                    fn (int $n) => \sprintf('%s %s à « %s ».', Notifier::andOthers($me, $n), $n > 1 ? 'participent' : 'participe', $titre),
                    '/evenements/' . $evenement->getId(),
                    'inscriptions:' . $evenement->getId(),
                );
            }
        }

        $sync = $participation->isSynchronise() ? GoogleCalendarSync::STATUS_ADDED : $this->google->add($participation);

        return $this->json($this->detail($evenement, $me) + ['synchronisation' => $sync]);
    }

    /** DELETE /api/evenements/{id}/participation — "Je ne participe plus" (also removed from Google Agenda). */
    #[Route('/api/evenements/{id}/participation', name: 'api_evenements_leave', requirements: ['id' => '\d+'], methods: ['DELETE'])]
    public function leave(int $id, #[CurrentUser] Etudiant $me): JsonResponse
    {
        $evenement = $this->find($id, EvenementVoter::VIEW);

        if (($participation = $this->participations->findOneFor($evenement, $me)) !== null) {
            $this->google->remove($participation);
            $evenement->removeParticipation($participation);
            $this->em->remove($participation);
            $this->em->flush();
        }

        return $this->json($this->detail($evenement, $me));
    }

    /** POST /api/evenements/{id}/google — retry adding one event to my Google Agenda (after an error). */
    #[Route('/api/evenements/{id}/google', name: 'api_evenements_google_sync', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function syncOne(int $id, #[CurrentUser] Etudiant $me): JsonResponse
    {
        $evenement = $this->find($id, EvenementVoter::VIEW);
        $participation = $this->participations->findOneFor($evenement, $me);
        if ($participation === null) {
            return $this->json(['code' => 409, 'message' => 'Inscrivez-vous d’abord à cet événement.'], Response::HTTP_CONFLICT);
        }

        $sync = $this->google->add($participation);

        return $this->json($this->detail($evenement, $me) + ['synchronisation' => $sync]);
    }

    // ---------------------------------------------------------------------

    /** @return Etudiant[] */
    private function participants(Evenement $e): array
    {
        return array_map(fn (Participation $p) => $p->getEtudiant(), $e->getParticipations()->toArray());
    }

    private function detail(Evenement $e, Etudiant $me): array
    {
        return $this->presenter->detail($e, $me, $this->memberships->rolesByGroupFor($me), $this->participations->findOneFor($e, $me));
    }

    private function find(int $id, string $attribute, string $message = 'Événement réservé aux membres du groupe.'): Evenement
    {
        $evenement = $this->evenements->find($id) ?? throw $this->createNotFoundException('Événement introuvable.');
        $this->denyAccessUnlessGranted($attribute, $evenement, $message);

        return $evenement;
    }

    private function dateParam(mixed $value): ?\DateTimeImmutable
    {
        if (!\is_string($value) || $value === '') {
            return null;
        }
        try {
            return new \DateTimeImmutable($value, new \DateTimeZone('UTC'));
        } catch (\Exception) {
            return null;
        }
    }

    private function violation(string $field, string $message): JsonResponse
    {
        return $this->json(
            ['code' => 422, 'message' => 'Données invalides.', 'violations' => [['propertyPath' => $field, 'title' => $message]]],
            Response::HTTP_UNPROCESSABLE_ENTITY,
        );
    }
}
