<?php

namespace App\Tests\Support;

use App\Service\RealtimePublisher;

/**
 * Test double of RealtimePublisher (see config/services.yaml, when@test):
 * records every update instead of sending it to the Mercure hub.
 * Static so the records survive the kernel reboot between test requests.
 */
final class RecordingRealtimePublisher extends RealtimePublisher
{
    /** @var list<array{topic: string, data: array}> */
    public static array $published = [];

    public function __construct()
    {
        // No hub, no logger: nothing is sent.
    }

    public function publish(string $topic, array $data): bool
    {
        self::$published[] = ['topic' => $topic, 'data' => $data];

        return true;
    }

    public static function reset(): void
    {
        self::$published = [];
    }
}
