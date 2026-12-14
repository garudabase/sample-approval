<?php

declare(strict_types=1);

namespace App\Module\Approval\DTO;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class CreateAttachmentCommentRequest
{
    public function __construct(
        #[Assert\NotBlank(message: 'Comment is required.')]
        #[Assert\Length(min: 1, max: 2000)]
        public string $comment,
        #[Assert\Choice(choices: ['region', 'text', 'page'])]
        public string $anchor_type = 'region',
        #[Assert\Positive]
        public ?int $page_number = null,
        #[Assert\Range(min: 0, max: 100)]
        public ?float $x = null,
        #[Assert\Range(min: 0, max: 100)]
        public ?float $y = null,
        #[Assert\Range(min: 0, max: 100)]
        public ?float $width = null,
        #[Assert\Range(min: 0, max: 100)]
        public ?float $height = null,
        #[Assert\Length(max: 1000)]
        public ?string $quoted_text = null,
        #[Assert\Uuid]
        public ?string $parent_id = null,
    ) {
    }
}
