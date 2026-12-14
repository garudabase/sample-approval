<?php

declare(strict_types=1);

namespace App\Module\Approval\Entity;

use App\Module\Auth\Entity\User;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'approval_histories')]
#[ORM\Index(columns: ['request_id'], name: 'idx_approval_histories_request_id')]
class ApprovalHistory
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid')]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: ApprovalRequest::class, inversedBy: 'history')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ApprovalRequest $request;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $actor;

    #[ORM\Column(length: 24)]
    private string $stage;

    #[ORM\Column(length: 32)]
    private string $action;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $comment;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    public function __construct(
        ApprovalRequest $request,
        User $actor,
        string $stage,
        string $action,
        ?string $comment = null,
    ) {
        $this->id = Uuid::v7();
        $this->request = $request;
        $this->actor = $actor;
        $this->stage = $stage;
        $this->action = $action;
        $this->comment = $comment;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getRequest(): ApprovalRequest
    {
        return $this->request;
    }

    public function getActor(): User
    {
        return $this->actor;
    }

    public function getStage(): string
    {
        return $this->stage;
    }

    public function getAction(): string
    {
        return $this->action;
    }

    public function getComment(): ?string
    {
        return $this->comment;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
