<?php

declare(strict_types=1);

namespace App\Core\Http;

use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\Service\ResetInterface;

final class RequestIdContext implements ResetInterface
{
    private ?string $traceId = null;
    private ?string $actorId = null;
    private ?string $sessionId = null;
    private ?string $clientIp = null;

    public function getTraceId(): string
    {
        return $this->traceId ??= Uuid::v7()->toRfc4122();
    }

    public function setTraceId(string $traceId): void
    {
        $this->traceId = $traceId;
    }

    public function getActorId(): ?string
    {
        return $this->actorId;
    }

    public function setActorId(?string $actorId): void
    {
        $this->actorId = $actorId;
    }

    public function getSessionId(): ?string
    {
        return $this->sessionId;
    }

    public function setSessionId(?string $sessionId): void
    {
        $this->sessionId = $sessionId;
    }

    public function getClientIp(): ?string
    {
        return $this->clientIp;
    }

    public function setClientIp(?string $clientIp): void
    {
        $this->clientIp = $clientIp;
    }

    public function reset(): void
    {
        $this->traceId = null;
        $this->actorId = null;
        $this->sessionId = null;
        $this->clientIp = null;
    }
}
