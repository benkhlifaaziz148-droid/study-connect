<?php

namespace App\Service;

use App\Entity\Etudiant;
use App\Entity\Group;
use App\Enum\TypeNotification;
use App\Repository\MembershipRepository;
use App\Repository\RessourceRepository;
use App\Service\Assistant\AssistantClient;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Deletes a group and everything that depends on it. Used by the group's administrator
 * (GroupController) and by the platform administrators (AdminController, account deletion).
 *
 * The database deletes memberships, messages, resources, events (ON DELETE CASCADE);
 * this service also does what the database can't: remove the events from Google Agenda,
 * delete the resource files from the disk and from the AI assistant, and notify the members.
 */
final class GroupDeletion
{
    public function __construct(
        private readonly MembershipRepository $memberships,
        private readonly RessourceRepository $ressources,
        private readonly RessourceFileStorage $storage,
        private readonly EvenementCleanup $evenements,
        private readonly Notifier $notifier,
        private readonly AssistantClient $assistant,
        private readonly EntityManagerInterface $em,
    ) {
    }

    /** @param string|null $message notification sent to the members (null = none) */
    public function delete(Group $group, ?Etudiant $by, ?string $message): void
    {
        $this->evenements->beforeGroupDeleted($group);
        $members = array_map(fn ($m) => $m->getEtudiant(), $this->memberships->findMembersOf($group));
        $files = $this->ressources->filePathsOfGroup($group);
        $documents = $this->ressources->documentIdsOfGroup($group);

        $this->em->remove($group);
        $this->em->flush();

        foreach ($files as $file) {
            $this->storage->delete($file);
        }
        $this->assistant->remove($documents);
        if ($message !== null) {
            $this->notifier->notify($members, TypeNotification::GROUPE_SUPPRIME, $by, $message, '/groupes');
        }
    }
}
