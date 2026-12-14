<?php

declare(strict_types=1);

namespace App\Module\AuditLog\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'audit_logs')]
#[ORM\Index(name: 'idx_audit_trace_id', columns: ['trace_id'])]
#[ORM\Index(name: 'idx_audit_actor_id', columns: ['actor_id'])]
#[ORM\Index(name: 'idx_audit_event', columns: ['event'])]
#[ORM\Index(name: 'idx_audit_created_at', columns: ['created_at'])]
class AuditLog
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid')]
    private Uuid $id;

    #[ORM\Column(length: 64)]
    private string $traceId;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $actorId;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $sessionId;

    #[ORM\Column(length: 45, nullable: true)]
    private ?string $ipAddress;

    #[ORM\Column(length: 120)]
    private string $event;

    #[ORM\Column(length: 64)]
    private string $targetType;

    #[ORM\Column(length: 64)]
    private string $targetId;

    #[ORM\Column(length: 32)]
    private string $outcome;

    /** @var array<string, mixed> */
    #[ORM\Column(type: Types::JSON)]
    private array $context;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    /**
     * @param array<string, mixed> $context
     */
    public function __construct(
        string $traceId,
        ?string $actorId,
        ?string $sessionId,
        ?string $ipAddress,
        string $event,
        string $targetType,
        string $targetId,
        string $outcome,
        array $context = [],
    ) {
        $this->id = Uuid::v7();
        $this->traceId = $traceId;
        $this->actorId = $actorId;
        $this->sessionId = $sessionId;
        $this->ipAddress = $ipAddress;
        $this->event = $event;
        $this->targetType = $targetType;
        $this->targetId = $targetId;
        $this->outcome = $outcome;
        $this->context = $context;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getTraceId(): string
    {
        return $this->traceId;
    }

    public function getActorId(): ?string
    {
        return $this->actorId;
    }

    public function getSessionId(): ?string
    {
        return $this->sessionId;
    }

    public function getIpAddress(): ?string
    {
        return $this->ipAddress;
    }

    public function getEvent(): string
    {
        return $this->event;
    }

    public function getTargetType(): string
    {
        return $this->targetType;
    }

    public function getTargetId(): string
    {
        return $this->targetId;
    }

    public function getOutcome(): string
    {
        return $this->outcome;
    }

    /**
     * @return array<string, mixed>
     */
    public function getContext(): array
    {
        return $this->context;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
