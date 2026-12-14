<?php

declare(strict_types=1);

namespace App\Module\Approval\Entity;

use App\Module\Auth\Entity\User;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'approval_requests')]
#[ORM\Index(columns: ['requester_id'], name: 'idx_approval_requester_id')]
#[ORM\Index(columns: ['status'], name: 'idx_approval_status')]
class ApprovalRequest
{
    public const string STATUS_DRAFT = 'draft';
    public const string STATUS_SUBMITTED = 'submitted';
    public const string STATUS_IN_REVIEW = 'in_review';
    public const string STATUS_PENDING_APPROVAL = 'pending_approval';
    public const string STATUS_REVISION_REQUESTED = 'revision_requested';
    public const string STATUS_APPROVED = 'approved';
    public const string STATUS_REJECTED = 'rejected';

    #[ORM\Id]
    #[ORM\Column(type: 'uuid')]
    private Uuid $id;

    #[ORM\Column(length: 24, unique: true)]
    private string $requestNumber;

    #[ORM\Column(length: 180)]
    private string $title;

    #[ORM\Column(length: 40)]
    private string $category;

    #[ORM\Column(type: Types::DECIMAL, precision: 16, scale: 2, nullable: true)]
    private ?string $amount = null;

    #[ORM\Column(length: 8)]
    private string $currency = 'IDR';

    #[ORM\Column(type: Types::TEXT)]
    private string $payloadSummary;

    #[ORM\Column(length: 32)]
    private string $status = self::STATUS_DRAFT;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $requester;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $reviewer = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $approver = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $submittedAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $reviewedAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $decidedAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $updatedAt;

    /** @var Collection<int, ApprovalHistory> */
    #[ORM\OneToMany(targetEntity: ApprovalHistory::class, mappedBy: 'request', cascade: ['remove'])]
    #[ORM\OrderBy(['createdAt' => 'ASC'])]
    private Collection $history;

    /** @var Collection<int, ApprovalAttachment> */
    #[ORM\OneToMany(targetEntity: ApprovalAttachment::class, mappedBy: 'request', cascade: ['remove'])]
    #[ORM\OrderBy(['createdAt' => 'ASC'])]
    private Collection $attachments;

    public function __construct(
        User $requester,
        string $title,
        string $payloadSummary,
        string $category = 'procurement',
        ?string $amount = null,
        string $currency = 'IDR',
    ) {
        $now = new \DateTimeImmutable();
        $this->id = Uuid::v7();
        $this->requestNumber = 'APR-'.$now->format('Y').'-'.strtoupper(bin2hex(random_bytes(3)));
        $this->requester = $requester;
        $this->title = $title;
        $this->payloadSummary = $payloadSummary;
        $this->category = $category;
        $this->amount = $amount;
        $this->currency = strtoupper($currency);
        $this->createdAt = $now;
        $this->updatedAt = $now;
        $this->history = new ArrayCollection();
        $this->attachments = new ArrayCollection();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getRequestNumber(): string
    {
        return $this->requestNumber;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): void
    {
        $this->title = $title;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getCategory(): string
    {
        return $this->category;
    }

    public function setCategory(string $category): void
    {
        $this->category = $category;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getAmount(): ?string
    {
        return $this->amount;
    }

    public function setAmount(?string $amount): void
    {
        $this->amount = $amount;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function setCurrency(string $currency): void
    {
        $this->currency = strtoupper($currency);
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getPayloadSummary(): string
    {
        return $this->payloadSummary;
    }

    public function setPayloadSummary(string $payloadSummary): void
    {
        $this->payloadSummary = $payloadSummary;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function setStatus(string $status): void
    {
        $now = new \DateTimeImmutable();
        $this->status = $status;
        $this->updatedAt = $now;

        if (self::STATUS_SUBMITTED === $status) {
            $this->submittedAt ??= $now;
        } elseif (self::STATUS_PENDING_APPROVAL === $status) {
            $this->reviewedAt = $now;
        } elseif (\in_array($status, [self::STATUS_APPROVED, self::STATUS_REJECTED], true)) {
            $this->decidedAt = $now;
        }
    }

    public function getRequester(): User
    {
        return $this->requester;
    }

    public function getReviewer(): ?User
    {
        return $this->reviewer;
    }

    public function setReviewer(?User $reviewer): void
    {
        $this->reviewer = $reviewer;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getApprover(): ?User
    {
        return $this->approver;
    }

    public function setApprover(?User $approver): void
    {
        $this->approver = $approver;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getSubmittedAt(): ?\DateTimeImmutable
    {
        return $this->submittedAt;
    }

    public function getReviewedAt(): ?\DateTimeImmutable
    {
        return $this->reviewedAt;
    }

    public function getDecidedAt(): ?\DateTimeImmutable
    {
        return $this->decidedAt;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * @return Collection<int, ApprovalHistory>
     */
    public function getHistory(): Collection
    {
        return $this->history;
    }

    /**
     * @return Collection<int, ApprovalAttachment>
     */
    public function getAttachments(): Collection
    {
        return $this->attachments;
    }
}
