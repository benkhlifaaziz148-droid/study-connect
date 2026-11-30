<?php

namespace App\Enum;

/** Kind of shared resource (Module 5): an uploaded file or a web link. */
enum TypeRessource: string
{
    case DOCUMENT = 'DOCUMENT';
    case LIEN = 'LIEN';
}
