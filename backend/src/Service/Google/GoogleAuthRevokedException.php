<?php

namespace App\Service\Google;

/**
 * The student's Google authorization is no longer valid (access removed in their Google account,
 * refresh token expired, or unreadable token): the connection is dropped and they can reconnect.
 */
final class GoogleAuthRevokedException extends GoogleApiException
{
}
