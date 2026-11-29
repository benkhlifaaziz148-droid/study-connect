<?php

namespace App\Enum;

/**
 * Année d'étude. Stored in the database as its string value (e.g. "L1").
 */
enum Annee: string
{
    case L1 = 'L1';
    case L2 = 'L2';
    case L3 = 'L3';
    case M1 = 'M1';
    case M2 = 'M2';
}
