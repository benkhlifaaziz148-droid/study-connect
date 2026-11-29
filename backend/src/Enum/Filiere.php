<?php

namespace App\Enum;

/**
 * Filières du département Technologies de l'Informatique (ISET Rades).
 * Stored in the database as its string value (e.g. "DSI").
 */
enum Filiere: string
{
    case DSI = 'DSI';
    case SEM = 'SEM';
    case RESEAU = 'RESEAU';
    case MPDAM = 'MPDAM';
    case BI = 'BI';
    case IDERIA = 'IDERIA';
}
