<?php

namespace App\Dto;

use App\Entity\Commentaire;
use Symfony\Component\Validator\Constraints as Assert;

/** Body of POST /api/ressources/{id}/commentaires. */
final class CommentaireRequest
{
    #[Assert\NotBlank(message: 'Le commentaire est vide.')]
    #[Assert\Length(max: Commentaire::MAX_LENGTH, maxMessage: 'Le commentaire ne doit pas dépasser {{ limit }} caractères.')]
    public readonly string $contenu;

    public function __construct(string $contenu = '')
    {
        $this->contenu = trim(str_replace("\r\n", "\n", $contenu));
    }
}
