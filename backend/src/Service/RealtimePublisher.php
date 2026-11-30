<?php

namespace App\Service;

use Psr\Log\LoggerInterface;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;

/**
 * Publishes real-time events to the Mercure hub.
 *
 * Topics (IRIs, never shown to users):
 *   https://studyconnect.local/groupes/{id}     → chat of a group (messages, "is typing")
 *   https://studyconnect.local/etudiants/{id}   → personal events (notifications, Sprint 6)
 *
 * Every update is PRIVATE: the hub only delivers it to browsers whose subscriber token
 * (the "mercureAuthorization" cookie, see MercureController) lists that topic.
 */
class RealtimePublisher
{
    private const BASE = 'https://studyconnect.local';

    public function __construct(
        private readonly HubInterface $hub,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function groupTopic(int $groupId): string
    {
        return self::BASE . '/groupes/' . $groupId;
    }

    public static function studentTopic(int $etudiantId): string
    {
        return self::BASE . '/etudiants/' . $etudiantId;
    }

    /**
     * Never throws: if the hub is down the message is still saved, and clients
     * catch up through the history API when they reconnect.
     */
    public function publish(string $topic, array $data): bool
    {
        try {
            $this->hub->publish(new Update($topic, json_encode($data, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE), private: true));

            return true;
        } catch (\Throwable $e) {
            $this->logger->error('Mercure publish failed: ' . $e->getMessage(), ['topic' => $topic]);

            return false;
        }
    }
}
