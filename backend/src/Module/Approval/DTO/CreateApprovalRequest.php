<?php

declare(strict_types=1);

namespace App\Module\Approval\DTO;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class CreateApprovalRequest
{
    public function __construct(
        #[Assert\NotBlank(message: 'Title is required.')]
        #[Assert\Length(min: 3, max: 180)]
        public string $title = '',
        #[Assert\NotBlank(message: 'Summary/justification is required.')]
        #[Assert\Length(min: 5, max: 5000)]
        public string $payload_summary = '',
        #[Assert\Choice(choices: ['procurement', 'expense', 'access', 'change', 'general'])]
        public string $category = 'procurement',
        public ?string $amount = null,
        #[Assert\Length(min: 3, max: 8)]
        public string $currency = 'IDR',
        public bool $submit = false,
    ) {
    }
}
