<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Module\Auth\Service\MfaService;
use OTPHP\TOTP;
use PHPUnit\Framework\TestCase;

final class MfaServiceTest extends TestCase
{
    public function testGenerateAndVerifyTotp(): void
    {
        $service = new MfaService();
        $secret = $service->generateSecret();

        self::assertStringContainsString('otpauth://totp/', $service->getProvisioningUri($secret, 'user@example.com'));

        $validCode = TOTP::createFromSecret($secret)->now();
        self::assertTrue($service->verifyCode($secret, $validCode));
        self::assertFalse($service->verifyCode($secret, '000000'));
        self::assertFalse($service->verifyCode($secret, 'invalid'));
    }
}
