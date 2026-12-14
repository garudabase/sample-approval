<?php

declare(strict_types=1);

namespace App\Module\Middleware\EventSubscriber;

use App\Core\Http\RequestIdContext;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Uid\Uuid;

final readonly class CorrelationIdSubscriber implements EventSubscriberInterface
{
    public const string HEADER_NAME = 'X-Request-Id';

    public function __construct(
        private RequestIdContext $context,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => ['onKernelRequest', 255],
            KernelEvents::RESPONSE => ['onKernelResponse', -255],
        ];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $incoming = $request->headers->get(self::HEADER_NAME);

        $traceId = (null !== $incoming && 1 === preg_match('/^[a-zA-Z0-9_-]{8,64}$/', $incoming))
            ? $incoming
            : Uuid::v7()->toRfc4122();

        $this->context->setTraceId($traceId);
        $this->context->setClientIp($request->getClientIp());
    }

    public function onKernelResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $event->getResponse()->headers->set(self::HEADER_NAME, $this->context->getTraceId());
    }
}
