<?php

namespace App\Service;

use App\Entity\Etudiant;
use App\Entity\Group;
use App\Entity\Membership;
use App\Enum\GroupRole;
use App\Repository\MembershipRepository;

/**
 * Turns groups into the JSON returned by the API. Student data here is always the
 * PUBLIC subset (never the email).
 */
final class GroupPresenter
{
    public function __construct(private readonly MembershipRepository $memberships)
    {
    }

    /**
     * Card data for lists.
     *
     * @param array<int, GroupRole> $myRoles from MembershipRepository::rolesByGroupFor() (one query for the whole list)
     */
    public function summary(Group $group, array $myRoles = []): array
    {
        $role = $myRoles[$group->getId()] ?? null;
        $count = $group->getMemberCount();

        return [
            'id' => $group->getId(),
            'nom' => $group->getNom(),
            'description' => $group->getDescription(),
            'filiere' => $group->getFiliere()?->value,
            'quota' => $group->getQuota(),
            'membres' => $count,
            'statut' => $count >= $group->getQuota() ? 'complet' : 'ouvert',
            'tags' => $group->getTags(),
            'createdAt' => $group->getCreatedAt()->format(\DATE_ATOM),
            'createur' => $this->student($group->getCreateur()),
            'estMembre' => $role !== null,
            'estAdmin' => $role === GroupRole::ADMIN,
        ];
    }

    /** Full page data: summary + members list. */
    public function detail(Group $group, Etudiant $me): array
    {
        $members = $this->memberships->findMembersOf($group);
        $myRoles = [];
        foreach ($members as $m) {
            if ($m->getEtudiant()->getId() === $me->getId()) {
                $myRoles[$group->getId()] = $m->getRole();
            }
        }

        return $this->summary($group, $myRoles) + [
            'membresListe' => array_map(fn (Membership $m) => $this->student($m->getEtudiant()) + [
                'role' => $m->getRole()->value,
                'joinedAt' => $m->getJoinedAt()->format(\DATE_ATOM),
            ], $members),
        ];
    }

    private function student(?Etudiant $e): ?array
    {
        if ($e === null) {
            return null;
        }

        return [
            'id' => $e->getId(),
            'prenom' => $e->getPrenom(),
            'nom' => $e->getNom(),
            'photo' => $e->getPhoto(),
            'filiere' => $e->getFiliere()->value,
            'annee' => $e->getAnnee()->value,
        ];
    }
}
