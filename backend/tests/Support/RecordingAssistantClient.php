<?php

namespace App\Tests\Support;

use App\Entity\Ressource;
use App\Service\Assistant\AssistantClient;
use App\Service\Assistant\AssistantException;

/**
 * Test double of AssistantClient (see config/services.yaml, when@test): remembers what was
 * indexed, removed and asked. Static so it survives the kernel reboot between test requests.
 */
final class RecordingAssistantClient extends AssistantClient
{
    /** @var array<int, string>|null known documents, null = service down */
    public static ?array $documents = [];

    /** @var list<array{question: string, documents: int[]}> */
    public static array $asked = [];

    /** @var list<array{number: int, document: int, page: int}> */
    public static array $sources = [];

    public function __construct()
    {
        // No HTTP client: nothing is sent.
    }

    public static function reset(): void
    {
        self::$documents = [];
        self::$asked = [];
        self::$sources = [];
    }

    public function index(Ressource $r): void
    {
        if (self::$documents !== null && self::supports($r)) {
            self::$documents[$r->getId()] = 'pret';
        }
    }

    public function remove(array $ids): void
    {
        if (self::$documents !== null) {
            self::$documents = array_diff_key(self::$documents, array_flip($ids));
        }
    }

    public function statuses(): ?array
    {
        return self::$documents;
    }

    public function ask(string $question, array $ids): array
    {
        if (self::$documents === null) {
            throw new AssistantException("L'assistant ne répond pas pour le moment.", 503);
        }
        self::$asked[] = ['question' => $question, 'documents' => $ids];

        return ['answer' => 'Réponse [1].', 'sources' => self::$sources];
    }
}
