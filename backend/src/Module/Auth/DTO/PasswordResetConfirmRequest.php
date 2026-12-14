<?php

declare(strict_types=1);

namespace App\Module\Auth\DTO;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class PasswordResetConfirmRequest
{
    public function __construct(
        #[Assert\NotBlank]
        public string $token,

        #[Assert\NotBlank]
        #[Assert\Length(min: 12, max: 128)]
        public string $newPassword,
    ) {
    }
}
