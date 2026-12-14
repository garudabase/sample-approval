<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Core\Security\ProdSecretGuardSubscriber;
use PHPUnit\Framework\TestCase;

final class ProdSecretGuardSubscriberTest extends TestCase
{
    public function testAllowsDevDefaultsInNonProd(): void
    {
        $guard = new ProdSecretGuardSubscriber('dev', '', '!ChangeMe!', 'postgresql://app:!ChangeMe!@127.0.0.1:5432/app');
        $this->expectNotToPerformAssertions();
        $guard->assertProductionSecrets();
    }

    public function testRejectsWeakSecretInProd(): void
    {
        $guard = new ProdSecretGuardSubscriber('prod', 'short', 'strong-passphrase', 'postgresql://app:strong@db:5432/app');

        $this->expectException(\RuntimeException::class);
        $guard->assertProductionSecrets();
    }

    public function testRejectsDefaultDbPasswordInProd(): void
    {
        $guard = new ProdSecretGuardSubscriber('prod', str_repeat('a', 32), 'strong-passphrase', 'postgresql://app:!ChangeMe!@db:5432/app');

        $this->expectException(\RuntimeException::class);
        $guard->assertProductionSecrets();
    }
}
