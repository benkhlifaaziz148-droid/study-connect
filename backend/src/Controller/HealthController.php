<?php

namespace App\Controller;

use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
class HealthController
{
    #[Route('/api/health', name: 'api_health', methods: ['GET'])]
    public function __invoke(Connection $connection, LoggerInterface $logger): JsonResponse
    {
        try {
            $connection->executeQuery('SELECT 1')->fetchOne();
            $database = 'ok';
        } catch (\Throwable $e) {
            // Public endpoint: the details (host, user…) go to the log only.
            $logger->error('Health check: database unreachable', ['exception' => $e]);
            $database = 'error';
        }

        return new JsonResponse([
            'status' => 'ok',
            'database' => $database,
        ], $database === 'ok' ? 200 : 503);
    }
}
