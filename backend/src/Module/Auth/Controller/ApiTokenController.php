<?php

declare(strict_types=1);

namespace App\Module\Auth\Controller;

use App\Module\AuditLog\Service\AuditLogger;
use App\Module\Auth\DTO\CreateApiTokenRequest;
use App\Module\Auth\Entity\ApiToken;
use App\Module\Auth\Entity\User;
use App\Module\Auth\Security\ApiKeyAuthenticator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Uid\Uuid;

#[Route('/api/v1/auth/tokens')]
final class ApiTokenController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly AuditLogger $auditLogger,
    ) {
    }

    #[Route('', name: 'api_v1_auth_tokens_list', methods: ['GET'])]
    public function list(#[CurrentUser] User $user): JsonResponse
    {
        /** @var list<ApiToken> $tokens */
        $tokens = $this->entityManager->getRepository(ApiToken::class)->findBy(
            ['user' => $user],
            ['createdAt' => 'DESC'],
        );

        return $this->json([
            'tokens' => array_map(static fn (ApiToken $token): array => [
                'id' => $token->getId()->toRfc4122(),
                'name' => $token->getName(),
                'token_prefix' => $token->getTokenPrefix(),
                'scopes' => $token->getScopes(),
                'expires_at' => $token->getExpiresAt()?->format(\DateTimeInterface::ATOM),
                'last_used_at' => $token->getLastUsedAt()?->format(\DateTimeInterface::ATOM),
                'revoked_at' => $token->getRevokedAt()?->format(\DateTimeInterface::ATOM),
                'created_at' => $token->getCreatedAt()->format(\DateTimeInterface::ATOM),
            ], $tokens),
        ]);
    }

    #[Route('', name: 'api_v1_auth_tokens_create', methods: ['POST'])]
    public function create(
        #[CurrentUser] User $user,
        #[MapRequestPayload] CreateApiTokenRequest $dto,
    ): JsonResponse {
        $rawSecret = bin2hex(random_bytes(24));
        $plainToken = ApiKeyAuthenticator::TOKEN_PREFIX.$rawSecret;
        $tokenPrefix = substr($plainToken, 0, 15);
        $tokenHash = hash('sha256', $plainToken);

        $expiresAt = null !== $dto->expires_in_days
            ? (new \DateTimeImmutable())->modify(sprintf('+%d days', $dto->expires_in_days))
            : null;

        $token = new ApiToken($user, trim($dto->name), $tokenPrefix, $tokenHash, $expiresAt);
        $this->entityManager->persist($token);
        $this->entityManager->flush();

        $this->auditLogger->logAudit('api_token.created', 'api_token', $token->getId()->toRfc4122(), 'success', [
            'name' => $token->getName(),
            'token_prefix' => $token->getTokenPrefix(),
        ]);

        return $this->json([
            'id' => $token->getId()->toRfc4122(),
            'name' => $token->getName(),
            'token_prefix' => $token->getTokenPrefix(),
            'plain_token' => $plainToken,
            'expires_at' => $token->getExpiresAt()?->format(\DateTimeInterface::ATOM),
            'created_at' => $token->getCreatedAt()->format(\DateTimeInterface::ATOM),
        ], Response::HTTP_CREATED);
    }

    #[Route('/{id}', name: 'api_v1_auth_tokens_revoke', methods: ['DELETE'])]
    public function revoke(string $id, #[CurrentUser] User $user): JsonResponse
    {
        try {
            $uuid = Uuid::fromString($id);
        } catch (\InvalidArgumentException) {
            throw new NotFoundHttpException('API token not found.');
        }

        /** @var ApiToken|null $token */
        $token = $this->entityManager->getRepository(ApiToken::class)->find($uuid);
        if (!$token instanceof ApiToken) {
            throw new NotFoundHttpException('API token not found.');
        }

        if (!$token->getUser()->getId()->equals($user->getId()) && !\in_array('ROLE_SUPER_ADMIN', $user->getRoles(), true)) {
            throw new AccessDeniedHttpException('You cannot revoke another user API token.');
        }

        $token->revoke();
        $this->entityManager->flush();

        $this->auditLogger->logAudit('api_token.revoked', 'api_token', $token->getId()->toRfc4122());

        return $this->json(['message' => 'API token revoked.']);
    }
}
