<?php

declare(strict_types=1);

namespace App\Core\Observability;

use App\Core\Http\RequestIdContext;
use App\Core\Security\PiiMasker;
use Sentry\Event;
use Sentry\EventHint;

final readonly class SentryBeforeSendCallback
{
    public function __construct(
        private PiiMasker $piiMasker,
        private RequestIdContext $requestContext,
    ) {
    }

    public function __invoke(Event $event, ?EventHint $hint): Event
    {
        $event->setTag('trace_id', $this->requestContext->getTraceId());

        /** @var array<string, mixed> $extra */
        $extra = $this->piiMasker->maskArray($event->getExtra());
        $event->setExtra($extra);

        /** @var array<string, mixed> $maskedRequest */
        $maskedRequest = $this->piiMasker->maskArray($event->getRequest());
        $event->setRequest($maskedRequest);

        return $event;
    }
}
