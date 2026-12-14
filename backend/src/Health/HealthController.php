<?php

declare(strict_types=1);

namespace App\Health;

use Doctrine\DBAL\Connection;
use OpenApi\Attributes as OA;
use Predis\ClientInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[OA\Tag(name: 'Health')]
final class HealthController extends AbstractController
{
    public function __construct(
        private readonly Connection $connection,
        private readonly ClientInterface $redis,
    ) {
    }

    #[OA\Get(
        summary: 'Liveness probe',
        security: [],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Service is alive',
                content: new OA\JsonContent(example: ['status' => 'ok']),
            ),
        ],
    )]
    #[Route('/health/live', name: 'health_live', methods: ['GET'])]
    public function live(): JsonResponse
    {
        return $this->json(['status' => 'ok']);
    }

    #[OA\Get(
        summary: 'Readiness probe (PostgreSQL & Redis)',
        security: [],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Dependencies are healthy',
                content: new OA\JsonContent(example: [
                    'status' => 'ok',
                    'checks' => ['database' => 'ok', 'redis' => 'ok'],
                ]),
            ),
            new OA\Response(response: 503, description: 'Service degraded'),
        ],
    )]
    #[Route('/health/ready', name: 'health_ready', methods: ['GET'])]
    public function ready(): JsonResponse
    {
        $checks = [
            'database' => 'ok',
            'redis' => 'ok',
        ];
        $healthy = true;

        try {
            $this->connection->executeQuery('SELECT 1');
        } catch (\Throwable) {
            $checks['database'] = 'error';
            $healthy = false;
        }

        try {
            $this->redis->ping();
        } catch (\Throwable) {
            $checks['redis'] = 'error';
            $healthy = false;
        }

        return $this->json(
            ['status' => $healthy ? 'ok' : 'degraded', 'checks' => $checks],
            $healthy ? Response::HTTP_OK : Response::HTTP_SERVICE_UNAVAILABLE,
        );
    }
}
