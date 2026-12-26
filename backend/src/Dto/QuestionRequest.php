<?php

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/** Body of POST /api/assistant/questions. Without groupe or ressource: all my groups. */
final class QuestionRequest
{
    public const MAX_LENGTH = 1000;

    #[Assert\NotBlank(message: 'Écrivez votre question.')]
    #[Assert\Length(max: self::MAX_LENGTH, maxMessage: 'La question ne doit pas dépasser {{ limit }} caractères.')]
    public readonly string $question;

    public function __construct(
        string $question = '',
        public readonly ?int $groupe = null,
        public readonly ?int $ressource = null,
    ) {
        $this->question = trim(str_replace("\r\n", "\n", $question));
    }
}
