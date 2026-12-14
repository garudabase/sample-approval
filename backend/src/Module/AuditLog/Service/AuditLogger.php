<?php

declare(strict_types=1);

namespace App\Module\AuditLog\Service;

use App\Core\Http\RequestIdContext;
use App\Core\Security\PiiMasker;
use App\Module\AuditLog\Entity\AuditLog;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class AuditLogger
{
    public function __construct(
        #[Autowire(service: 'monolog.logger.security')]
        private LoggerInterface $securityLogger,
        #[Autowire(service: 'monolog.logger.audit')]
        private LoggerInterface $auditLogger,
        private RequestIdContext $requestContext,
        private PiiMasker $piiMasker,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @param array<string, mixed> $context
     */
    public function logSecurity(
        string $event,
        string $outcome,
        array $context = [],
        string $level = 'warning',
    ): void {
        $payload = array_merge($this->piiMasker->maskArray($context), [
            'event' => $event,
            'outcome' => $outcome,
        ]);

        match ($level) {
            'critical' => $this->securityLogger->critical($event, $payload),
            'error' => $this->securityLogger->error($event, $payload),
            'info' => $this->securityLogger->info($event, $payload),
            default => $this->securityLogger->warning($event, $payload),
        };
    }

    /**
     * @param array<string, mixed> $context
     */
    public function logAudit(
        string $event,
        string $targetType,
        string $targetId,
        string $outcome = 'success',
        array $context = [],
    ): void {
        /** @var array<string, mixed> $maskedContext */
        $maskedContext = $this->piiMasker->maskArray($context);

        $this->auditLogger->info($event, [
            'event' => $event,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'outcome' => $outcome,
            'context' => $maskedContext,
        ]);

        $entry = new AuditLog(
            traceId: $this->requestContext->getTraceId(),
            actorId: $this->requestContext->getActorId(),
            sessionId: $this->requestContext->getSessionId(),
            ipAddress: $this->requestContext->getClientIp(),
            event: $event,
            targetType: $targetType,
            targetId: $targetId,
            outcome: $outcome,
            context: $maskedContext,
        );

        $this->entityManager->persist($entry);
        $this->entityManager->flush();
    }
}
