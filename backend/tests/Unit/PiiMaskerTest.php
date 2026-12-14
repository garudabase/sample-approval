<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Core\Security\PiiMasker;
use PHPUnit\Framework\TestCase;

final class PiiMaskerTest extends TestCase
{
    public function testMasksSensitiveKeysRecursively(): void
    {
        $masker = new PiiMasker();
        $input = [
            'email' => 'user@example.com',
            'password' => 'SuperSecret123!',
            'nested' => [
                'refresh_token' => 'abc123',
                'authorization' => 'Bearer xyz',
                'action' => 'login',
            ],
        ];

        $masked = $masker->maskArray($input);

        self::assertSame('user@example.com', $masked['email']);
        self::assertSame('[REDACTED]', $masked['password']);
        self::assertIsArray($masked['nested']);
        self::assertSame('[REDACTED]', $masked['nested']['refresh_token']);
        self::assertSame('[REDACTED]', $masked['nested']['authorization']);
        self::assertSame('login', $masked['nested']['action']);
    }
}
