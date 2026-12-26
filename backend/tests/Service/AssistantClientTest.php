<?php

namespace App\Tests\Service;

use App\Service\Assistant\AssistantClient;
use App\Service\Assistant\AssistantException;
use App\Service\RessourceFileStorage;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/** The real client: what it sends, and what happens when the AI service fails. */
final class AssistantClientTest extends TestCase
{
    private function client(MockResponse $response, string $url = 'http://ai:8000'): AssistantClient
    {
        return new AssistantClient(new MockHttpClient($response), new RessourceFileStorage(sys_get_temp_dir()), new NullLogger(), $url);
    }

    public function testAskSendsTheAllowedDocuments(): void
    {
        $response = new MockResponse('{"answer": "Oui [1].", "sources": []}');
        self::assertSame('Oui [1].', $this->client($response)->ask('Pourquoi ?', [3 => 7, 5 => 9])['answer']);
        self::assertSame('http://ai:8000/ask', $response->getRequestUrl());
        self::assertSame(['question' => 'Pourquoi ?', 'documents' => [7, 9]], json_decode($response->getRequestOptions()['body'], true));
    }

    public function testFailuresNeverBreakTheResources(): void
    {
        $down = fn () => new MockResponse('', ['error' => 'Connection refused']);
        $this->client($down())->remove([1]);
        self::assertNull($this->client($down())->statuses());
        self::assertNull($this->client(new MockResponse('', ['http_code' => 503]))->statuses());
        self::assertNull($this->client(new MockResponse('{}'), '')->statuses(), 'AI_URL empty = no assistant');
        self::assertSame([4 => 'pret'], $this->client(new MockResponse('{"4": "pret"}'))->statuses());
    }

    public function testQuotaAndOutageHaveTheirOwnStatus(): void
    {
        foreach ([429 => 429, 502 => 503, 500 => 503] as $received => $expected) {
            try {
                $this->client(new MockResponse('{}', ['http_code' => $received]))->ask('x', [1]);
                self::fail('Exception expected');
            } catch (AssistantException $e) {
                self::assertSame($expected, $e->status);
            }
        }
    }
}
