<?php

namespace App\Dto;

use App\Entity\Message;
use Symfony\Component\Validator\Constraints as Assert;

/** Body of POST /api/groupes/{id}/messages. Line breaks are kept, surrounding spaces removed. */
final class MessageRequest
{
    #[Assert\NotBlank(message: 'Le message est vide.')]
    #[Assert\Length(max: Message::MAX_LENGTH, maxMessage: 'Le message ne doit pas dépasser {{ limit }} caractères.')]
    public readonly string $contenu;

    public function __construct(string $contenu = '')
    {
        // Normalize Windows line breaks, trim, and collapse 3+ empty lines into 2.
        $text = trim(str_replace("\r\n", "\n", $contenu));
        $this->contenu = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;
    }
}
