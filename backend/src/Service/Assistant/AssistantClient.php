<?php

namespace App\Service\Assistant;

use App\Entity\Ressource;
use App\Service\RessourceFileStorage;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Client of the internal AI service (folder ai/): indexes the documents and answers questions.
 * AI_URL empty = no assistant, everything else works normally.
 *
 * index() and remove() never throw: sharing or deleting a resource must succeed even if the
 * AI service is down. AssistantSync catches up later.
 */
class AssistantClient
{
    /** Formats the AI service can read (a subset of RessourceFileStorage::ALLOWED). */
    public const FORMATS = ['pdf', 'docx', 'pptx'];

    public function __construct(
        private readonly HttpClientInterface $http,
        private readonly RessourceFileStorage $storage,
        private readonly LoggerInterface $logger,
        #[Autowire('%env(AI_URL)%')]
        private readonly string $url,
    ) {
    }

    public static function supports(Ressource $r): bool
    {
        return \in_array(strtolower(pathinfo((string) $r->getCheminFichier(), \PATHINFO_EXTENSION)), self::FORMATS, true);
    }

    /** Sends a document to be indexed (in the background, by the AI service). */
    public function index(Ressource $r): void
    {
        if ($this->url === '' || !self::supports($r)) {
            return;
        }
        $file = @fopen($this->storage->absolutePath((string) $r->getCheminFichier()), 'r');
        if ($file === false) {
            $this->logger->error('Assistant: file of resource {id} not found.', ['id' => $r->getId()]);

            return;
        }

        try {
            $this->http->request('PUT', $this->url . '/documents/' . $r->getId(), [
                'query' => ['name' => $r->getNomFichier()],
                'headers' => ['Content-Type' => 'application/octet-stream'],
                'body' => $file,
                'timeout' => 5,
                'max_duration' => 20,
            ])->getContent();
        } catch (ExceptionInterface $e) {
            $this->logger->error('Assistant: resource {id} not sent: {error}', ['id' => $r->getId(), 'error' => $e->getMessage()]);
        } finally {
            fclose($file);
        }
    }

    /** @param int[] $ids resources that no longer exist */
    public function remove(array $ids): void
    {
        if ($this->url === '' || $ids === []) {
            return;
        }

        try {
            $this->http->request('POST', $this->url . '/documents/remove', [
                'json' => ['documents' => array_values($ids)],
                'timeout' => 5,
            ])->getContent();
        } catch (ExceptionInterface $e) {
            $this->logger->error('Assistant: resources not removed: {error}', ['error' => $e->getMessage()]);
        }
    }

    /** @return array<int, string>|null status per resource id, null if the assistant is unavailable */
    public function statuses(): ?array
    {
        if ($this->url === '') {
            return null;
        }

        try {
            return $this->http->request('GET', $this->url . '/documents', ['timeout' => 5])->toArray();
        } catch (ExceptionInterface $e) {
            $this->logger->warning('Assistant unavailable: {error}', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * @param int[] $ids the ONLY resources the answer may come from
     * @return array{answer: string, sources: list<array{number: int, document: int, page: int}>}
     *
     * @throws AssistantException
     */
    public function ask(string $question, array $ids): array
    {
        if ($this->url === '') {
            throw new AssistantException("L'assistant n'est pas disponible.", 503);
        }

        try {
            $response = $this->http->request('POST', $this->url . '/ask', [
                'json' => ['question' => $question, 'documents' => array_values($ids)],
                'timeout' => 50,
                'max_duration' => 50, // below the 60 s limit of nginx
            ]);
            if ($response->getStatusCode() === 429) {
                throw new AssistantException("L'assistant reçoit trop de questions en ce moment. Réessayez dans une minute.", 429);
            }

            return $response->toArray();
        } catch (ExceptionInterface $e) {
            $this->logger->error('Assistant: no answer: {error}', ['error' => $e->getMessage()]);

            throw new AssistantException("L'assistant ne répond pas pour le moment. Réessayez dans quelques instants.", 503, $e);
        }
    }
}
