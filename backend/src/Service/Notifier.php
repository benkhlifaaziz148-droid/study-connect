<?php

namespace App\Service;

use App\Entity\Etudiant;
use App\Entity\Notification;
use App\Enum\TypeNotification;
use App\Repository\NotificationRepository;
use App\Repository\ParticipationRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Creates notifications and pushes them in real time (Mercure, each student's private topic).
 *
 *   $notifier->notify($members, TypeNotification::MESSAGE, $me, fn (int $n) => "…", '/groupes/7/discussion', 'groupe:7');
 *
 *  - the actor never notifies themself;
 *  - a student who turned the category off gets nothing (not saved, not pushed);
 *  - with a key, an UNREAD notification with the same key is updated (compteur + 1) instead of
 *    adding a new line: the text callback receives the new count.
 * Never blocks the action: Mercure being down only delays the bell until the next page load.
 */
class Notifier
{
    private const TIME_ZONE = 'Africa/Tunis';

    public function __construct(
        private readonly NotificationRepository $notifications,
        private readonly ParticipationRepository $participations,
        private readonly NotificationPresenter $presenter,
        private readonly RealtimePublisher $realtime,
        private readonly EntityManagerInterface $em,
    ) {
    }

    /**
     * @param iterable<Etudiant>         $destinataires
     * @param string|callable(int):string $texte text, or fn (int $compteur) for grouped notifications
     *
     * @return Notification[] the notifications created or updated
     */
    public function notify(iterable $destinataires, TypeNotification $type, ?Etudiant $acteur, string|callable $texte, string $lien, ?string $cle = null): array
    {
        $done = [];
        $seen = [];
        foreach ($destinataires as $etudiant) {
            $id = $etudiant->getId();
            if (isset($seen[$id]) || ($acteur !== null && $id === $acteur->getId()) || !$etudiant->veutNotifications($type->categorie())) {
                continue;
            }
            $seen[$id] = true;

            $existing = $cle !== null ? $this->notifications->findUnreadByKey($etudiant, $type, $cle) : null;
            if ($existing !== null) {
                $done[] = $existing->regrouper($acteur, \is_callable($texte) ? $texte($existing->getCompteur() + 1) : $texte);
            } else {
                $notification = new Notification($etudiant, $type, $acteur, \is_callable($texte) ? $texte(1) : $texte, $lien, $cle);
                $this->em->persist($notification);
                $done[] = $notification;
            }
        }

        if ($done !== []) {
            $this->em->flush();
            foreach ($done as $notification) {
                $this->push($notification->getDestinataire(), ['type' => 'notification', 'notification' => $this->presenter->present($notification)]);
            }
        }

        return $done;
    }

    /** Marks a key as read (e.g. the chat of a group was opened) and updates the student's other tabs. */
    public function markRead(Etudiant $etudiant, ?string $cle = null): int
    {
        $changed = $this->notifications->markRead($etudiant, $cle);
        if ($changed > 0) {
            $this->push($etudiant, ['type' => 'lues', 'cle' => $cle]);
        }

        return $changed;
    }

    /**
     * Reminders for the student's events starting within 24 hours, created the first time the
     * notifications are loaded in that window (no cron needed). One reminder per event.
     */
    public function createReminders(Etudiant $etudiant): void
    {
        if (!$etudiant->veutNotifications('evenements')) {
            return;
        }

        $now = new \DateTimeImmutable();
        foreach ($this->participations->upcomingFor($etudiant) as $participation) {
            $e = $participation->getEvenement();
            if ($e->getDebut() <= $now || $e->getDebut() > $now->modify('+24 hours')) {
                continue;
            }
            $cle = 'rappel:' . $e->getId();
            if ($this->notifications->exists($etudiant, TypeNotification::EVENEMENT_RAPPEL, $cle)) {
                continue;
            }
            $this->em->persist(new Notification(
                $etudiant,
                TypeNotification::EVENEMENT_RAPPEL,
                null,
                \sprintf('Rappel : « %s » commence %s.', $e->getTitre(), $this->whenSoon($e->getDebut())),
                '/evenements/' . $e->getId(),
                $cle,
            ));
        }
        $this->em->flush();
    }

    public function unreadCount(Etudiant $etudiant): int
    {
        return $this->notifications->countUnread($etudiant);
    }

    // ---- text helpers shared by the controllers ----------------------------

    /** "samedi 5 décembre à 14:00" (Tunis time). */
    public function dateLabel(\DateTimeImmutable $date): string
    {
        $formatter = new \IntlDateFormatter('fr_FR', \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, self::TIME_ZONE, null, "EEEE d MMMM 'à' HH:mm");

        return (string) $formatter->format($date);
    }

    /** "Sami", "Sami et Ines", "Sami et 3 autres" (grouped notifications). */
    public static function andOthers(Etudiant $acteur, int $count): string
    {
        return $count <= 1 ? $acteur->getPrenom() : \sprintf('%s et %d autre%s', $acteur->getPrenom(), $count - 1, $count > 2 ? 's' : '');
    }

    public static function excerpt(string $text, int $max = 80): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');

        return mb_strlen($text) > $max ? rtrim(mb_substr($text, 0, $max - 1)) . '…' : $text;
    }

    private function whenSoon(\DateTimeImmutable $debut): string
    {
        $tz = new \DateTimeZone(self::TIME_ZONE);
        $day = $debut->setTimezone($tz)->format('Y-m-d');
        $time = $debut->setTimezone($tz)->format('H:i');

        return match ($day) {
            (new \DateTimeImmutable('now', $tz))->format('Y-m-d') => "aujourd’hui à $time",
            (new \DateTimeImmutable('tomorrow', $tz))->format('Y-m-d') => "demain à $time",
            default => 'le ' . $this->dateLabel($debut),
        };
    }

    private function push(Etudiant $etudiant, array $data): void
    {
        $this->realtime->publish(RealtimePublisher::studentTopic($etudiant->getId()), $data + ['nonLues' => $this->notifications->countUnread($etudiant)]);
    }
}
