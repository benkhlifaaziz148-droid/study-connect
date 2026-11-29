<?php

namespace App\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
class HealthController
{
    #[Route('/api/health', name: 'api_health', methods: ['GET'])]
    public function __invoke(Connection $connection): JsonResponse
    {
        try {
            $connection->executeQuery('SELECT 1')->fetchOne();
            $database = 'ok';
        } catch (\Throwable $e) {
            $database = 'error: ' . $e->getMessage();
        }

        return new JsonResponse([
            'status' => 'ok',
            'database' => $database,
        ], $database === 'ok' ? 200 : 503);
    }
}
