<?php

namespace App\EventListener;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Validator\Exception\ValidationFailedException;

/**
 * Every error under /api is returned as JSON (never an HTML error page),
 * so the React frontend can always read it the same way.
 *
 * Priority -10: runs AFTER Symfony Security's listener (priority 1), which turns
 * "not logged in / forbidden" into the JWT 401/403 responses.
 */
#[AsEventListener(event: KernelEvents::EXCEPTION, priority: -10)]
final class ApiExceptionListener
{
    public function __invoke(ExceptionEvent $event): void
    {
        if (!str_starts_with($event->getRequest()->getPathInfo(), '/api')) {
            return;
        }

        $exception = $event->getThrowable();

        // Leave authentication / authorization errors to Symfony Security.
        if ($exception instanceof AuthenticationException || $exception instanceof AccessDeniedException) {
            return;
        }
        $status = $exception instanceof HttpExceptionInterface ? $exception->getStatusCode() : 500;
        $body = ['code' => $status, 'message' => $status === 500 ? 'Erreur interne du serveur.' : $exception->getMessage()];

        // #[MapRequestPayload] validation errors → 422 with one entry per invalid field.
        $previous = $exception->getPrevious();
        if ($previous instanceof ValidationFailedException) {
            $body['message'] = 'Données invalides.';
            $body['violations'] = [];
            foreach ($previous->getViolations() as $violation) {
                $body['violations'][] = [
                    'propertyPath' => $violation->getPropertyPath(),
                    'title' => $violation->getMessage(),
                ];
            }
        }

        $headers = $exception instanceof HttpExceptionInterface ? $exception->getHeaders() : [];
        $event->setResponse(new JsonResponse($body, $status, $headers));
    }
}
