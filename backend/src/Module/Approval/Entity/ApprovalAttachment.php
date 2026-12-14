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
#[ORM\Table(name: 'approval_attachments')]
#[ORM\Index(columns: ['request_id'], name: 'idx_approval_attachment_request_id')]
class ApprovalAttachment
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid')]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: ApprovalRequest::class, inversedBy: 'attachments')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ApprovalRequest $request;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $uploadedBy;

    #[ORM\Column(length: 255)]
    private string $originalName;

    #[ORM\Column(length: 120)]
    private string $mimeType;

    #[ORM\Column(type: Types::INTEGER)]
    private int $sizeBytes;

    #[ORM\Column(length: 255)]
    private string $storageKey;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    /** @var Collection<int, ApprovalAttachmentComment> */
    #[ORM\OneToMany(targetEntity: ApprovalAttachmentComment::class, mappedBy: 'attachment', cascade: ['remove'])]
    #[ORM\OrderBy(['createdAt' => 'ASC'])]
    private Collection $comments;

    public function __construct(
        ApprovalRequest $request,
        User $uploadedBy,
        string $originalName,
        string $mimeType,
        int $sizeBytes,
        string $storageKey,
    ) {
        $this->id = Uuid::v7();
        $this->request = $request;
        $this->uploadedBy = $uploadedBy;
        $this->originalName = $originalName;
        $this->mimeType = $mimeType;
        $this->sizeBytes = $sizeBytes;
        $this->storageKey = $storageKey;
        $this->createdAt = new \DateTimeImmutable();
        $this->comments = new ArrayCollection();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getRequest(): ApprovalRequest
    {
        return $this->request;
    }

    public function getUploadedBy(): User
    {
        return $this->uploadedBy;
    }

    public function getOriginalName(): string
    {
        return $this->originalName;
    }

    public function getMimeType(): string
    {
        return $this->mimeType;
    }

    public function getSizeBytes(): int
    {
        return $this->sizeBytes;
    }

    public function getStorageKey(): string
    {
        return $this->storageKey;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    /**
     * @return Collection<int, ApprovalAttachmentComment>
     */
    public function getComments(): Collection
    {
        return $this->comments;
    }
}
