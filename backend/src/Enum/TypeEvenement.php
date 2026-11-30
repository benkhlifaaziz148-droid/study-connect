<?php

namespace App\Enum;

/** Kind of event (Module 6): shown as a colored badge in the app and as a title prefix in Google Agenda. */
enum TypeEvenement: string
{
    case REVISION = 'REVISION';
    case ATELIER = 'ATELIER';
    case REUNION = 'REUNION';
    case SOUTENANCE = 'SOUTENANCE';
    case EXAMEN = 'EXAMEN';
    case AUTRE = 'AUTRE';

    public function label(): string
    {
        return match ($this) {
            self::REVISION => 'Révision',
            self::ATELIER => 'Atelier',
            self::REUNION => 'Réunion',
            self::SOUTENANCE => 'Soutenance',
            self::EXAMEN => 'Examen',
            self::AUTRE => 'Autre',
        };
    }
}
