<?php

declare(strict_types=1);

namespace App\Module\Middleware\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Contracts\Translation\LocaleAwareInterface;

final readonly class LocaleSubscriber implements EventSubscriberInterface
{
    /** @var list<string> */
    private const array SUPPORTED_LOCALES = ['en', 'id'];

    public function __construct(
        private LocaleAwareInterface $translator,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => ['onKernelRequest', 200],
        ];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $locale = $request->getPreferredLanguage(self::SUPPORTED_LOCALES) ?? 'en';

        $request->setLocale($locale);
        $this->translator->setLocale($locale);
    }
}
