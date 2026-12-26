<?php

namespace App\EventListener;

use App\Entity\Etudiant;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * Rate limit of every /api request (values in config/packages/framework.yaml):
 *
 *  1. per IP address, before anything else (also stops floods without a valid token). High on purpose:
 *     a whole classroom can share the campus address. Registration and password reset have a lower one;
 *  2. per student, once the JWT is verified: all requests, then changes (POST/PUT/DELETE), then uploads.
 *
 * Over the limit → 429 with a Retry-After header, as JSON (ApiExceptionListener).
 * Login attempts are limited by the firewall (login_throttling); chat and assistant in their controllers.
 */
final class RateLimitListener
{
    /** Chat routes have their own limit; reading notifications happens automatically while browsing. */
    private const NOT_A_CHANGE = ['api_chat_send', 'api_chat_typing', 'api_notifications_read', 'api_notifications_read_all'];
    private const UPLOADS = ['api_group_ressources_create', 'api_me_photo'];

    public function __construct(
        #[Target('api_ip.limiter')] private readonly RateLimiterFactoryInterface $perIp,
        #[Target('register_ip.limiter')] private readonly RateLimiterFactoryInterface $register,
        #[Target('password_ip.limiter')] private readonly RateLimiterFactoryInterface $password,
        #[Target('api_student.limiter')] private readonly RateLimiterFactoryInterface $perStudent,
        #[Target('api_write.limiter')] private readonly RateLimiterFactoryInterface $writes,
        #[Target('api_upload.limiter')] private readonly RateLimiterFactoryInterface $uploads,
        private readonly TokenStorageInterface $tokens,
    ) {
    }

    /** Before the router (32) and the firewall (8). */
    #[AsEventListener(event: KernelEvents::REQUEST, priority: 40)]
    public function limitAddress(RequestEvent $event): void
    {
        $request = $event->getRequest();
        $path = rawurldecode($request->getPathInfo());
        if (!$event->isMainRequest() || !str_starts_with($path, '/api')) {
            return;
        }

        $ip = 'ip-' . $request->getClientIp();
        $this->consume($this->perIp, $ip);
        if ($path === '/api/register') {
            $this->consume($this->register, $ip);
        } elseif ($path === '/api/forgot-password' || $path === '/api/reset-password') {
            $this->consume($this->password, $ip);
        }
    }

    /** Right after the firewall (8): the student is known. */
    #[AsEventListener(event: KernelEvents::REQUEST, priority: 7)]
    public function limitStudent(RequestEvent $event): void
    {
        $student = $this->tokens->getToken()?->getUser();
        if (!$event->isMainRequest() || !$student instanceof Etudiant) {
            return;
        }

        $request = $event->getRequest();
        $route = $request->attributes->get('_route');
        $key = 'student-' . $student->getId();

        $this->consume($this->perStudent, $key);
        if (!$request->isMethodSafe() && !\in_array($route, self::NOT_A_CHANGE, true)) {
            $this->consume($this->writes, $key);
        }
        if (\in_array($route, self::UPLOADS, true)) {
            $this->consume($this->uploads, $key);
        }
    }

    private function consume(RateLimiterFactoryInterface $limiter, string $key): void
    {
        $limit = $limiter->create($key)->consume();
        if (!$limit->isAccepted()) {
            throw new TooManyRequestsHttpException(
                max(1, $limit->getRetryAfter()->getTimestamp() - time()),
                'Trop de requêtes. Patientez un peu avant de réessayer.',
            );
        }
    }
}
