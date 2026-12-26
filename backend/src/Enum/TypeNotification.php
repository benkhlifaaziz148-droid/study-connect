<?php

namespace App\Enum;

/** Kind of notification (Sprint 7). Each one belongs to a category the student can turn off. */
enum TypeNotification: string
{
    case MESSAGE = 'MESSAGE';

    case GROUPE_NOUVEAU_MEMBRE = 'GROUPE_NOUVEAU_MEMBRE';
    case GROUPE_RETIRE = 'GROUPE_RETIRE';
    case GROUPE_ADMIN = 'GROUPE_ADMIN';
    case GROUPE_SUPPRIME = 'GROUPE_SUPPRIME';

    case EVENEMENT_NOUVEAU = 'EVENEMENT_NOUVEAU';
    case EVENEMENT_MODIFIE = 'EVENEMENT_MODIFIE';
    case EVENEMENT_ANNULE = 'EVENEMENT_ANNULE';
    case EVENEMENT_INSCRIPTION = 'EVENEMENT_INSCRIPTION';
    case EVENEMENT_RAPPEL = 'EVENEMENT_RAPPEL';

    case RESSOURCE_NOUVELLE = 'RESSOURCE_NOUVELLE';
    case RESSOURCE_COMMENTAIRE = 'RESSOURCE_COMMENTAIRE';
    case RESSOURCE_LIKE = 'RESSOURCE_LIKE';

    // Message from the administration to every student (cannot be turned off).
    case ANNONCE = 'ANNONCE';

    public const CATEGORIES = ['messages', 'groupes', 'evenements', 'ressources'];

    public function categorie(): string
    {
        return match ($this) {
            self::MESSAGE => 'messages',
            self::GROUPE_NOUVEAU_MEMBRE, self::GROUPE_RETIRE, self::GROUPE_ADMIN, self::GROUPE_SUPPRIME => 'groupes',
            self::EVENEMENT_NOUVEAU, self::EVENEMENT_MODIFIE, self::EVENEMENT_ANNULE, self::EVENEMENT_INSCRIPTION, self::EVENEMENT_RAPPEL => 'evenements',
            self::RESSOURCE_NOUVELLE, self::RESSOURCE_COMMENTAIRE, self::RESSOURCE_LIKE => 'ressources',
            self::ANNONCE => 'annonces',
        };
    }
}
