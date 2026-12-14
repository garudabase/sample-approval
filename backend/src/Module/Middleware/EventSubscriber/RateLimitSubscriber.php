<?php

declare(strict_types=1);

namespace App\Module\Middleware\EventSubscriber;

use App\Module\AuditLog\Service\AuditLogger;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

final readonly class RateLimitSubscriber implements EventSubscriberInterface
{
    public function __construct(
        #[Autowire(service: 'limiter.api_global')]
        private RateLimiterFactoryInterface $apiGlobalLimiter,
        #[Autowire(service: 'limiter.auth_login')]
        private RateLimiterFactoryInterface $authLoginLimiter,
        #[Autowire(service: 'limiter.auth_refresh')]
        private RateLimiterFactoryInterface $authRefreshLimiter,
        private AuditLogger $auditLogger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => ['onKernelRequest', 50],
        ];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $path = $request->getPathInfo();

        if (str_starts_with($path, '/health/')) {
            return;
        }

        $ip = $request->getClientIp() ?? 'unknown';

        $limiter = match (true) {
            '/api/v1/auth/login' === $path && $request->isMethod('POST') => $this->authLoginLimiter->create('login_'.$ip),
            '/api/v1/auth/refresh' === $path && $request->isMethod('POST') => $this->authRefreshLimiter->create('refresh_'.$ip),
            default => $this->apiGlobalLimiter->create('global_'.$ip),
        };

        $limit = $limiter->consume();
        if (!$limit->isAccepted()) {
            $retryAfter = max(1, $limit->getRetryAfter()->getTimestamp() - time());
            $this->auditLogger->logSecurity('rate_limit.exceeded', 'blocked', [
                'path' => $path,
                'retry_after' => $retryAfter,
            ]);

            throw new TooManyRequestsHttpException($retryAfter, 'rate_limit.exceeded');
        }
    }
}
