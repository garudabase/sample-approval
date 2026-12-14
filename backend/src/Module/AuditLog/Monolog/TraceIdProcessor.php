<?php

declare(strict_types=1);

namespace App\Module\AuditLog\Monolog;

use App\Core\Http\RequestIdContext;
use Monolog\Attribute\AsMonologProcessor;
use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;

#[AsMonologProcessor]
final readonly class TraceIdProcessor implements ProcessorInterface
{
    public function __construct(
        private RequestIdContext $context,
    ) {
    }

    public function __invoke(LogRecord $record): LogRecord
    {
        return $record->with(extra: array_merge($record->extra, [
            'trace_id' => $this->context->getTraceId(),
            'actor_id' => $this->context->getActorId(),
            'session_id' => $this->context->getSessionId(),
            'ip' => $this->context->getClientIp(),
        ]));
    }
}
