<?php

declare(strict_types=1);

namespace App\Module\Auth\DTO;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class CreateApiTokenRequest
{
    public function __construct(
        #[Assert\NotBlank(message: 'Token name is required.')]
        #[Assert\Length(min: 2, max: 100)]
        public string $name = '',
        #[Assert\Range(min: 1, max: 365)]
        public ?int $expires_in_days = null,
    ) {
    }
}
