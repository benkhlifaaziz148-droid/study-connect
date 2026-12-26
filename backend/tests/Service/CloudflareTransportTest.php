<?php

namespace App\Tests\Service;

use App\Mailer\CloudflareTransportFactory;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Transport\Dsn;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/** Requests sent to Cloudflare Email Sending. No network: the answers are fakes. */
class CloudflareTransportTest extends TestCase
{
    public function testSendsTheEmail(): void
    {
        $seen = [];
        $sent = $this->send(function (string $method, string $url, array $options) use (&$seen) {
            $seen = [$method, $url, $options];

            return new JsonMockResponse(['success' => true, 'errors' => [], 'result' => ['message_id' => '<abc@exemple.tn>', 'delivered' => ['sami@isetr.tn']]]);
        });

        self::assertSame('<abc@exemple.tn>', $sent->getMessageId());
        self::assertSame(['POST', 'https://api.cloudflare.com/client/v4/accounts/compte123/email/sending/send'], [$seen[0], $seen[1]]);
        self::assertContains('Authorization: Bearer jeton/secret', $seen[2]['headers']);
        self::assertSame([
            'from' => ['address' => 'noreply@exemple.tn', 'name' => 'StudyConnect'],
            'to' => [['address' => 'sami@isetr.tn']],
            'subject' => 'Réinitialisation',
            'text' => 'Bonjour',
            'html' => '<p>Bonjour</p>',
        ], json_decode($seen[2]['body'], true));
    }

    public function testRefusalIsATransportErrorWithoutTheToken(): void
    {
        try {
            $this->send(fn () => new JsonMockResponse(['success' => false, 'errors' => [['code' => 10204, 'message' => 'sender_domain_not_configured']], 'result' => null], ['http_code' => 403]));
            self::fail('An error was expected');
        } catch (TransportExceptionInterface $e) {
            self::assertStringContainsString('sender_domain_not_configured [10204] (code 403)', $e->getMessage());
            self::assertStringNotContainsString('secret', $e->getMessage() . $e->getDebug());
        }
    }

    private function send(callable $answer): \Symfony\Component\Mailer\SentMessage
    {
        $factory = new CloudflareTransportFactory(null, new MockHttpClient($answer));

        return $factory->create(Dsn::fromString('cloudflare+api://compte123:jeton%2Fsecret@default'))->send(
            (new Email())->from(new Address('noreply@exemple.tn', 'StudyConnect'))->to('sami@isetr.tn')->subject('Réinitialisation')->text('Bonjour')->html('<p>Bonjour</p>'),
        );
    }
}
