<?php

declare(strict_types=1);

namespace App\Module\Middleware\EventSubscriber;

use App\Core\Http\RequestIdContext;
use Lexik\Bundle\JWTAuthenticationBundle\Event\JWTExpiredEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Event\JWTInvalidEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Event\JWTNotFoundEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Events;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class JwtProblemDetailsSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private RequestIdContext $requestContext,
        private TranslatorInterface $translator,
        private RequestStack $requestStack,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            Events::JWT_NOT_FOUND => 'onJwtNotFound',
            Events::JWT_INVALID => 'onJwtInvalid',
            Events::JWT_EXPIRED => 'onJwtExpired',
        ];
    }

    public function onJwtNotFound(JWTNotFoundEvent $event): void
    {
        $event->setResponse($this->buildProblemResponse('auth.token_required'));
    }

    public function onJwtInvalid(JWTInvalidEvent $event): void
    {
        $event->setResponse($this->buildProblemResponse('auth.token_invalid'));
    }

    public function onJwtExpired(JWTExpiredEvent $event): void
    {
        $event->setResponse($this->buildProblemResponse('auth.token_expired'));
    }

    private function buildProblemResponse(string $errorCode): JsonResponse
    {
        $locale = $this->requestStack->getCurrentRequest()?->getLocale() ?? 'en';

        $response = new JsonResponse([
            'type' => 'https://garudabase.dev/errors/401',
            'title' => 'Unauthorized',
            'status' => Response::HTTP_UNAUTHORIZED,
            'error_code' => $errorCode,
            'detail' => $this->translator->trans($errorCode, [], 'messages', $locale),
            'trace_id' => $this->requestContext->getTraceId(),
            'errors' => [],
        ], Response::HTTP_UNAUTHORIZED);

        $response->headers->set('Content-Type', 'application/problem+json');

        return $response;
    }
}
