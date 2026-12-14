<?php

declare(strict_types=1);

namespace App\Module\Auth\DTO;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class UpdateProfileRequest
{
    public function __construct(
        #[Assert\Length(max: 120)]
        public ?string $fullName = null,
    ) {
    }
}
