<?php

namespace App\Exception;

/**
 * A group business rule was broken (group full, already a member, admin leaving…).
 * Turned into an HTTP error (409 Conflict by default) by the controller.
 */
final class GroupRuleException extends \DomainException
{
    public function __construct(string $message, private readonly int $statusCode = 409)
    {
        parent::__construct($message);
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }
}
