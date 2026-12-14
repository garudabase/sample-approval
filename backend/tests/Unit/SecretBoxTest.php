<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Core\Security\SecretBox;
use PHPUnit\Framework\TestCase;

final class SecretBoxTest extends TestCase
{
    public function testEncryptDecryptRoundTripAndTamperRejection(): void
    {
        $box = new SecretBox('test-app-secret-value');
        $plaintext = 'JBSWY3DPEHPK3PXP';

        $encrypted = $box->encrypt($plaintext);
        self::assertNotSame($plaintext, $encrypted);
        self::assertSame($plaintext, $box->decrypt($encrypted));

        $this->expectException(\RuntimeException::class);
        $box->decrypt($encrypted.'tampered');
    }
}
