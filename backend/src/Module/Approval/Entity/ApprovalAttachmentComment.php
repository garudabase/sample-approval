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
#[ORM\Table(name: 'approval_attachment_comments')]
#[ORM\Index(columns: ['attachment_id'], name: 'idx_approval_att_comment_attachment_id')]
class ApprovalAttachmentComment
{
    public const string ANCHOR_REGION = 'region';
    public const string ANCHOR_TEXT = 'text';
    public const string ANCHOR_PAGE = 'page';

    #[ORM\Id]
    #[ORM\Column(type: 'uuid')]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: ApprovalAttachment::class, inversedBy: 'comments')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ApprovalAttachment $attachment;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $author;

    #[ORM\Column(type: Types::TEXT)]
    private string $comment;

    #[ORM\Column(length: 16)]
    private string $anchorType;

    #[ORM\Column(type: Types::INTEGER, nullable: true)]
    private ?int $pageNumber = null;

    #[ORM\Column(type: Types::FLOAT, nullable: true)]
    private ?float $x = null;

    #[ORM\Column(type: Types::FLOAT, nullable: true)]
    private ?float $y = null;

    #[ORM\Column(type: Types::FLOAT, nullable: true)]
    private ?float $width = null;

    #[ORM\Column(type: Types::FLOAT, nullable: true)]
    private ?float $height = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $quotedText = null;

    #[ORM\Column(type: Types::BOOLEAN)]
    private bool $resolved = false;

    #[ORM\ManyToOne(targetEntity: self::class, inversedBy: 'replies')]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?self $parent = null;

    /** @var Collection<int, self> */
    #[ORM\OneToMany(targetEntity: self::class, mappedBy: 'parent', cascade: ['remove'])]
    #[ORM\OrderBy(['createdAt' => 'ASC'])]
    private Collection $replies;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    public function __construct(
        ApprovalAttachment $attachment,
        User $author,
        string $comment,
        string $anchorType = self::ANCHOR_REGION,
        ?int $pageNumber = null,
        ?float $x = null,
        ?float $y = null,
        ?float $width = null,
        ?float $height = null,
        ?string $quotedText = null,
    ) {
        $this->id = Uuid::v7();
        $this->attachment = $attachment;
        $this->author = $author;
        $this->comment = $comment;
        $this->anchorType = $anchorType;
        $this->pageNumber = $pageNumber;
        $this->x = $x;
        $this->y = $y;
        $this->width = $width;
        $this->height = $height;
        $this->quotedText = $quotedText;
        $this->createdAt = new \DateTimeImmutable();
        $this->replies = new ArrayCollection();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getAttachment(): ApprovalAttachment
    {
        return $this->attachment;
    }

    public function getAuthor(): User
    {
        return $this->author;
    }

    public function getComment(): string
    {
        return $this->comment;
    }

    public function getAnchorType(): string
    {
        return $this->anchorType;
    }

    public function getPageNumber(): ?int
    {
        return $this->pageNumber;
    }

    public function getX(): ?float
    {
        return $this->x;
    }

    public function getY(): ?float
    {
        return $this->y;
    }

    public function getWidth(): ?float
    {
        return $this->width;
    }

    public function getHeight(): ?float
    {
        return $this->height;
    }

    public function getQuotedText(): ?string
    {
        return $this->quotedText;
    }

    public function isResolved(): bool
    {
        return $this->resolved;
    }

    public function setResolved(bool $resolved): void
    {
        $this->resolved = $resolved;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getParent(): ?self
    {
        return $this->parent;
    }

    public function setParent(?self $parent): void
    {
        $this->parent = $parent;
    }

    /**
     * @return Collection<int, self>
     */
    public function getReplies(): Collection
    {
        return $this->replies;
    }
}
