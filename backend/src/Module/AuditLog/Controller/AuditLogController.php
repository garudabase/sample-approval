<?php

declare(strict_types=1);

namespace App\Module\AuditLog\Controller;

use App\Module\AuditLog\Entity\AuditLog;
use Doctrine\ORM\EntityManagerInterface;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[OA\Tag(name: 'AuditLog')]
#[Route('/api/v1/audit-logs')]
final class AuditLogController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    #[OA\Get(
        summary: 'List paginated immutable audit logs (requires audit:read)',
        parameters: [
            new OA\Parameter(name: 'page', in: 'query', schema: new OA\Schema(type: 'integer', default: 1, minimum: 1)),
            new OA\Parameter(name: 'per_page', in: 'query', schema: new OA\Schema(type: 'integer', default: 25, maximum: 100, minimum: 1)),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Paginated audit logs list',
                content: new OA\JsonContent(example: [
                    'audit_logs' => [[
                        'id' => '0193c5a0-2222-7d3e-8f4a-1234567890ab',
                        'trace_id' => '0193c5a0-1b2c-7d3e-8f4a-000000000001',
                        'actor_id' => '0193c5a0-1b2c-7d3e-8f4a-1234567890ab',
                        'event' => 'role.created',
                        'target_type' => 'role',
                        'target_id' => '0193c5a0-1111-7d3e-8f4a-1234567890ab',
                        'outcome' => 'success',
                        'created_at' => '2026-12-13T12:30:00+00:00',
                    ]],
                    'meta' => [
                        'page' => 1,
                        'per_page' => 25,
                        'total' => 1,
                        'total_pages' => 1,
                    ],
                ]),
            ),
            new OA\Response(response: 403, description: 'Forbidden (missing audit:read)'),
        ],
    )]
    #[Route('', name: 'audit_logs_list', methods: ['GET'])]
    #[IsGranted('audit:read')]
    public function list(Request $request): JsonResponse
    {
        $page = max(1, $request->query->getInt('page', 1));
        $perPage = min(100, max(1, $request->query->getInt('per_page', 25)));
        $offset = ($page - 1) * $perPage;

        $repo = $this->entityManager->getRepository(AuditLog::class);
        $total = $repo->count([]);

        /** @var list<AuditLog> $logs */
        $logs = $repo->findBy([], ['createdAt' => 'DESC'], $perPage, $offset);

        $data = array_map(static fn (AuditLog $log): array => [
            'id' => $log->getId()->toRfc4122(),
            'trace_id' => $log->getTraceId(),
            'actor_id' => $log->getActorId(),
            'event' => $log->getEvent(),
            'target_type' => $log->getTargetType(),
            'target_id' => $log->getTargetId(),
            'outcome' => $log->getOutcome(),
            'created_at' => $log->getCreatedAt()->format(\DateTimeInterface::ATOM),
        ], $logs);

        return $this->json([
            'audit_logs' => $data,
            'meta' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'total_pages' => max(1, (int) ceil($total / $perPage)),
            ],
        ]);
    }
}
