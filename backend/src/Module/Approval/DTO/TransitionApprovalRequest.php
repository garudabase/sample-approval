<?php

declare(strict_types=1);

namespace App\Module\Approval\DTO;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class TransitionApprovalRequest
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Choice(choices: ['submit', 'resubmit', 'start_review', 'forward_to_approver', 'request_revision', 'approve', 'reject'])]
        public string $action = '',
        #[Assert\Length(max: 2000)]
        public ?string $comment = null,
    ) {
    }
}
