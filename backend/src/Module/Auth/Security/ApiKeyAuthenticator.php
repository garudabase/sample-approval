<?php

declare(strict_types=1);

namespace App\Module\Auth\Security;

use App\Core\Http\RequestIdContext;
use App\Module\Auth\Entity\ApiToken;
use App\Module\Auth\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;

final class ApiKeyAuthenticator extends AbstractAuthenticator
{
    public const string HEADER_NAME = 'X-Api-Key';
    public const string TOKEN_PREFIX = 'gb_pat_';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly RequestIdContext $requestIdContext,
    ) {
    }

    public function supports(Request $request): bool
    {
        return $request->headers->has(self::HEADER_NAME);
    }

    public function authenticate(Request $request): Passport
    {
        $rawKey = trim((string) $request->headers->get(self::HEADER_NAME));
        if ('' === $rawKey || !str_starts_with($rawKey, self::TOKEN_PREFIX)) {
            throw new CustomUserMessageAuthenticationException('Invalid API key format.');
        }

        $hash = hash('sha256', $rawKey);

        /** @var ApiToken|null $apiToken */
        $apiToken = $this->entityManager->getRepository(ApiToken::class)->findOneBy(['tokenHash' => $hash]);
        if (!$apiToken instanceof ApiToken || $apiToken->isRevoked() || $apiToken->isExpired()) {
            throw new CustomUserMessageAuthenticationException('Invalid, expired, or revoked API key.');
        }

        $user = $apiToken->getUser();
        if (User::STATUS_ACTIVE !== $user->getStatus()) {
            throw new CustomUserMessageAuthenticationException('User account is not active.');
        }

        $apiToken->markUsed();
        $this->entityManager->flush();

        return new SelfValidatingPassport(
            new UserBadge($user->getUserIdentifier(), static fn (): User => $user),
        );
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        return null;
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
        return new JsonResponse([
            'type' => 'https://garudabase.dev/errors/unauthorized',
            'title' => 'Unauthorized',
            'status' => Response::HTTP_UNAUTHORIZED,
            'detail' => $exception->getMessageKey(),
            'instance' => $request->getPathInfo(),
            'trace_id' => $this->requestIdContext->getTraceId(),
        ], Response::HTTP_UNAUTHORIZED, [
            'Content-Type' => 'application/problem+json',
        ]);
    }
}
