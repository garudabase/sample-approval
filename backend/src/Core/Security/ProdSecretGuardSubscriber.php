<?php

declare(strict_types=1);

namespace App\Core\Security;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

final readonly class ProdSecretGuardSubscriber implements EventSubscriberInterface
{
    public function __construct(
        #[Autowire(param: 'kernel.environment')]
        private string $environment,
        #[Autowire(env: 'APP_SECRET')]
        private string $appSecret,
        #[Autowire(env: 'JWT_PASSPHRASE')]
        private string $jwtPassphrase,
        #[Autowire(env: 'DATABASE_URL')]
        private string $databaseUrl,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => ['onKernelRequest', 250],
        ];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $this->assertProductionSecrets();
    }

    public function assertProductionSecrets(): void
    {
        if ('prod' !== $this->environment) {
            return;
        }

        if (\strlen($this->appSecret) < 32 || $this->containsPlaceholder($this->appSecret)) {
            throw new \RuntimeException('Production APP_SECRET must be at least 32 characters and not use placeholder values.');
        }

        if ('' === $this->jwtPassphrase || $this->containsPlaceholder($this->jwtPassphrase)) {
            throw new \RuntimeException('Production JWT_PASSPHRASE must be configured without placeholder values.');
        }

        if ($this->containsPlaceholder($this->databaseUrl)) {
            throw new \RuntimeException('Production DATABASE_URL must not use default !ChangeMe! or placeholder credentials.');
        }
    }

    private function containsPlaceholder(string $value): bool
    {
        return str_contains($value, '!ChangeMe!') || str_contains($value, 'REPLACE_WITH_');
    }
}
