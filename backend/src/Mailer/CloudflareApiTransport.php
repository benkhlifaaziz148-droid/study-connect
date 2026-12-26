<?php

namespace App\Mailer;

use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\HttpTransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractApiTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Contracts\HttpClient\Exception\DecodingExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Sends emails with the HTTPS API of Cloudflare Email Sending (works where SMTP is blocked).
 * MAILER_DSN=cloudflare+api://ACCOUNT_ID:API_TOKEN@default
 *
 * https://developers.cloudflare.com/email-service/api/send-emails/rest-api/
 */
final class CloudflareApiTransport extends AbstractApiTransport
{
    public function __construct(
        private readonly string $accountId,
        #[\SensitiveParameter] private readonly string $token,
        ?HttpClientInterface $client = null,
        ?EventDispatcherInterface $dispatcher = null,
        ?LoggerInterface $logger = null,
    ) {
        parent::__construct($client, $dispatcher, $logger);
    }

    public function __toString(): string
    {
        return 'cloudflare+api://api.cloudflare.com';
    }

    protected function doSendApi(SentMessage $sentMessage, Email $email, Envelope $envelope): ResponseInterface
    {
        $response = $this->client->request('POST', \sprintf('https://api.cloudflare.com/client/v4/accounts/%s/email/sending/send', rawurlencode($this->accountId)), [
            'auth_bearer' => $this->token,
            'json' => $this->payload($email, $envelope),
        ]);

        try {
            $status = $response->getStatusCode();
            $result = $response->toArray(false);
        } catch (DecodingExceptionInterface) {
            throw new HttpTransportException(\sprintf('Unable to send an email: unreadable answer from Cloudflare (code %d).', $status), $response);
        } catch (TransportExceptionInterface $e) {
            throw new HttpTransportException('Could not reach the Cloudflare API.', $response, 0, $e);
        }

        if ($status !== 200 || ($result['success'] ?? false) !== true) {
            $errors = array_map(fn (array $e) => \sprintf('%s [%s]', $e['message'] ?? '?', $e['code'] ?? '?'), $result['errors'] ?? []);

            throw new HttpTransportException(\sprintf('Unable to send an email: %s (code %d).', implode(', ', $errors) ?: 'unknown error', $status), $response);
        }

        if (isset($result['result']['message_id'])) {
            $sentMessage->setMessageId($result['result']['message_id']);
        }

        return $response;
    }

    private function payload(Email $email, Envelope $envelope): array
    {
        if ($email->getAttachments() !== []) {
            throw new \LogicException('CloudflareApiTransport does not send attachments yet.');
        }

        return array_filter([
            'from' => self::address($envelope->getSender()->getName() !== '' ? $envelope->getSender() : ($email->getFrom()[0] ?? $envelope->getSender())),
            'to' => array_map(self::address(...), $this->getRecipients($email, $envelope)),
            'cc' => array_map(self::address(...), $email->getCc()),
            'bcc' => array_map(self::address(...), $email->getBcc()),
            'reply_to' => isset($email->getReplyTo()[0]) ? self::address($email->getReplyTo()[0]) : null,
            'subject' => $email->getSubject(),
            'text' => $email->getTextBody(),
            'html' => $email->getHtmlBody(),
        ]);
    }

    /** @return array{address: string, name?: string} */
    private static function address(Address $a): array
    {
        return array_filter(['address' => $a->getAddress(), 'name' => $a->getName()]);
    }
}
