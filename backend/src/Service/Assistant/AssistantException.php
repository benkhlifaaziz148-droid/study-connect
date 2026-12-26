<?php

namespace App\Service\Assistant;

/** The AI service could not answer. The message can be shown to the student. */
final class AssistantException extends \RuntimeException
{
    public function __construct(string $message, public readonly int $status, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
