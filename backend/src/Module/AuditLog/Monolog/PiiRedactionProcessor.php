<?php

declare(strict_types=1);

namespace App\Module\AuditLog\Monolog;

use App\Core\Security\PiiMasker;
use Monolog\Attribute\AsMonologProcessor;
use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;

#[AsMonologProcessor]
final readonly class PiiRedactionProcessor implements ProcessorInterface
{
    public function __construct(
        private PiiMasker $masker,
    ) {
    }

    public function __invoke(LogRecord $record): LogRecord
    {
        /** @var array<string, mixed> $context */
        $context = $this->masker->maskArray($record->context);
        /** @var array<string, mixed> $extra */
        $extra = $this->masker->maskArray($record->extra);

        return $record->with(context: $context, extra: $extra);
    }
}
