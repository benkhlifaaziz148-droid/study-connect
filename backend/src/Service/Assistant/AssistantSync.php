<?php

namespace App\Service\Assistant;

use App\Entity\Ressource;
use App\Repository\RessourceRepository;

/**
 * Compares the resources with what the AI service knows, and repairs the differences:
 * documents shared before the assistant existed (or while it was down) are sent,
 * documents deleted while it was down are removed. Runs when a student opens the assistant.
 */
final class AssistantSync
{
    /** Documents sent per call, so that the page stays fast (it asks again while some are missing). */
    private const MAX_SENT = 5;

    public const NOT_SUPPORTED = 'non_supporte';
    private const WAITING = 'en_attente';

    public function __construct(
        private readonly AssistantClient $client,
        private readonly RessourceRepository $ressources,
    ) {
    }

    /**
     * @param Ressource[] $documents
     * @return array<int, string>|null status per resource id, null if the assistant is unavailable
     */
    public function statuses(array $documents): ?array
    {
        $known = $this->client->statuses();
        if ($known === null) {
            return null;
        }

        $this->client->remove(array_values(array_diff(array_keys($known), $this->ressources->existingIds(array_keys($known)))));

        $statuses = [];
        $sent = 0;
        foreach ($documents as $r) {
            $id = (int) $r->getId();
            if (!AssistantClient::supports($r)) {
                $statuses[$id] = self::NOT_SUPPORTED;
                continue;
            }
            if (!isset($known[$id]) && $sent < self::MAX_SENT) {
                $this->client->index($r);
                ++$sent;
            }
            $statuses[$id] = $known[$id] ?? self::WAITING;
        }

        return $statuses;
    }
}
