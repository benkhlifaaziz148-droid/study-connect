<?php

namespace App\Enum;

/** Role of a student inside a work group. The creator becomes ADMIN. */
enum GroupRole: string
{
    case ADMIN = 'ADMIN';
    case MEMBRE = 'MEMBRE';
}
