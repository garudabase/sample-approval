<?php

declare(strict_types=1);

namespace App\Module\Auth\DTO;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class ChangePasswordRequest
{
    public function __construct(
        #[Assert\NotBlank]
        public string $currentPassword,

        #[Assert\NotBlank]
        #[Assert\Length(min: 12, max: 128)]
        public string $newPassword,
    ) {
    }
}
