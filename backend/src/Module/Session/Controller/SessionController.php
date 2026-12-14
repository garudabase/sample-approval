<?php

declare(strict_types=1);

namespace App\Module\Session\Controller;

use App\Module\AccessControl\Security\PermissionVoter;
use App\Module\Auth\Entity\User;
use App\Module\Session\Entity\UserSession;
use App\Module\Session\Service\SessionManager;
use Doctrine\ORM\EntityManagerInterface;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[OA\Tag(name: 'Session')]
#[Route('/api/v1/sessions')]
final class SessionController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly SessionManager $sessionManager,
    ) {
    }

    #[OA\Get(
        summary: 'List active sessions for the authenticated user',
        responses: [
            new OA\Response(
                response: 200,
                description: 'Active sessions list',
                content: new OA\JsonContent(example: [
                    'sessions' => [[
                        'id' => '0193c5a0-9999-7d3e-8f4a-abcdef123456',
                        'ip_address' => '127.0.0.1',
                        'user_agent' => 'Mozilla/5.0',
                        'last_seen_at' => '2026-12-13T12:30:00+00:00',
                        'expires_at' => '2026-12-27T12:30:00+00:00',
                    ]],
                ]),
            ),
            new OA\Response(response: 401, description: 'Unauthorized'),
        ],
    )]
    #[Route('', name: 'sessions_list', methods: ['GET'])]
    public function list(#[CurrentUser] User $user): JsonResponse
    {
        /** @var list<UserSession> $sessions */
        $sessions = $this->entityManager->getRepository(UserSession::class)->findBy(
            ['user' => $user, 'revokedAt' => null],
            ['lastSeenAt' => 'DESC'],
        );

        $data = array_map(static fn (UserSession $s): array => [
            'id' => $s->getId()->toRfc4122(),
            'ip_address' => $s->getIpAddress(),
            'user_agent' => $s->getUserAgent(),
            'last_seen_at' => $s->getLastSeenAt()->format(\DateTimeInterface::ATOM),
            'expires_at' => $s->getExpiresAt()->format(\DateTimeInterface::ATOM),
        ], $sessions);

        return $this->json(['sessions' => $data]);
    }

    #[OA\Delete(
        summary: 'Revoke a specific session (owner or sessions:revoke_any)',
        responses: [
            new OA\Response(response: 204, description: 'Session revoked'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 404, description: 'Session not found'),
        ],
    )]
    #[Route('/{id}', name: 'sessions_revoke', methods: ['DELETE'])]
    public function revoke(string $id): JsonResponse
    {
        $session = $this->entityManager->getRepository(UserSession::class)->find($id);
        if (!$session instanceof UserSession) {
            throw new NotFoundHttpException('session.not_found');
        }

        $this->denyAccessUnlessGranted(PermissionVoter::SESSION_REVOKE, $session);
        $this->sessionManager->revokeSession($session);

        return $this->json(null, Response::HTTP_NO_CONTENT);
    }

    #[OA\Delete(
        summary: 'Revoke all active sessions for the authenticated user',
        responses: [
            new OA\Response(
                response: 200,
                description: 'All sessions revoked',
                content: new OA\JsonContent(example: ['revoked_count' => 3]),
            ),
            new OA\Response(response: 401, description: 'Unauthorized'),
        ],
    )]
    #[Route('', name: 'sessions_revoke_all', methods: ['DELETE'])]
    public function revokeAll(#[CurrentUser] User $user): JsonResponse
    {
        $count = $this->sessionManager->revokeAllUserSessions($user);

        return $this->json(['revoked_count' => $count]);
    }
}
