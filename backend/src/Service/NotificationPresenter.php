<?php

namespace App\Service;

use App\Entity\Notification;

/** JSON shape of a notification. Actor = public data only (never the email). */
final class NotificationPresenter
{
    public function present(Notification $n): array
    {
        $a = $n->getActeur();

        return [
            'id' => $n->getId(),
            'type' => $n->getType()->value,
            'categorie' => $n->getType()->categorie(),
            'texte' => $n->getTexte(),
            'lien' => $n->getLien(),
            'compteur' => $n->getCompteur(),
            'lue' => $n->isLue(),
            'createdAt' => $n->getCreatedAt()->format(\DATE_ATOM),
            'acteur' => $a === null ? null : ['id' => $a->getId(), 'prenom' => $a->getPrenom(), 'nom' => $a->getNom(), 'photo' => $a->getPhoto()],
        ];
    }
}
