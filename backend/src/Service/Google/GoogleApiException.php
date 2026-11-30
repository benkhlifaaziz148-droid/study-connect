<?php

namespace App\Service\Google;

/** A Google API call failed (network, quota, 5xx…). The action in StudyConnect still succeeds. */
class GoogleApiException extends \RuntimeException
{
    public function __construct(string $message, private readonly int $status = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $status, $previous);
    }

    public function getStatus(): int
    {
        return $this->status;
    }
}
