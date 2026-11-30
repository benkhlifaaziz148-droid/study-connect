<?php

namespace App\Service;

use App\Entity\Etudiant;
use App\Entity\Evenement;
use App\Entity\Participation;
use App\Enum\GroupRole;

/** JSON shape of events. Student data = public subset only (never the email). */
final class EvenementPresenter
{
    private const PARTICIPANTS_SHOWN = 50;

    /**
     * @param array<int, GroupRole>     $myRoles  my role per group id (for "peutModifier")
     * @param array<int, int>           $counts   participants per event id
     * @param array<int, Participation> $mine     my participations by event id
     */
    public function summary(Evenement $e, Etudiant $me, array $myRoles, array $counts, array $mine): array
    {
        $now = new \DateTimeImmutable();
        $count = $counts[$e->getId()] ?? 0;
        $participation = $mine[$e->getId()] ?? null;
        $groupe = $e->getGroupe();

        return [
            'id' => $e->getId(),
            'titre' => $e->getTitre(),
            'description' => $e->getDescription(),
            'type' => $e->getType()->value,
            'debut' => $e->getDebut()->format(\DATE_ATOM),
            'fin' => $e->getFin()->format(\DATE_ATOM),
            'lieu' => $e->getLieu(),
            'lienVisio' => $e->getLienVisio(),
            'capacite' => $e->getCapacite(),
            'participants' => $count,
            'complet' => $e->getCapacite() !== null && $count >= $e->getCapacite(),
            'statut' => $e->getFin() <= $now ? 'termine' : ($e->getDebut() <= $now ? 'en_cours' : 'a_venir'),
            'groupe' => $groupe !== null ? ['id' => $groupe->getId(), 'nom' => $groupe->getNom()] : null,
            'createur' => $this->student($e->getCreateur()),
            'participe' => $participation !== null,
            'dansGoogleAgenda' => $participation?->isSynchronise() ?? false,
            'peutModifier' => $e->estDuCreateur($me) || ($groupe !== null && ($myRoles[$groupe->getId()] ?? null) === GroupRole::ADMIN),
        ];
    }

    public function detail(Evenement $e, Etudiant $me, array $myRoles, ?Participation $mine): array
    {
        $participations = $e->getParticipations()->slice(0, self::PARTICIPANTS_SHOWN);

        return $this->summary($e, $me, $myRoles, [$e->getId() => $e->getNombreParticipants()], $mine ? [$e->getId() => $mine] : []) + [
            'participantsListe' => array_map(fn (Participation $p) => $this->student($p->getEtudiant()), $participations),
        ];
    }

    private function student(?Etudiant $e): ?array
    {
        return $e === null ? null : [
            'id' => $e->getId(),
            'prenom' => $e->getPrenom(),
            'nom' => $e->getNom(),
            'photo' => $e->getPhoto(),
        ];
    }
}
