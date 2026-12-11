<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared;

use App\Shared\Infrastructure\Security\SymfonyPasswordHasher;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactory;

final class SymfonyPasswordHasherTest extends TestCase
{
    public function testDummyHashUsesConfiguredAlgorithmAndIsReused(): void
    {
        $hasher = $this->hasher(new ArrayAdapter(), 4);

        $dummyHash = $hasher->dummyHash();

        self::assertSame(PASSWORD_BCRYPT, password_get_info($dummyHash)['algo']);
        self::assertSame(4, password_get_info($dummyHash)['options']['cost'] ?? null);
        self::assertSame($dummyHash, $hasher->dummyHash());
        self::assertFalse($hasher->verify($dummyHash, ''));
    }

    public function testDummyHashIsRegeneratedWhenHasherParametersChange(): void
    {
        $cache = new ArrayAdapter();
        $oldHash = $this->hasher($cache, 4)->dummyHash();

        $newHash = $this->hasher($cache, 5)->dummyHash();

        self::assertNotSame($oldHash, $newHash);
        self::assertSame(5, password_get_info($newHash)['options']['cost'] ?? null);
    }

    private function hasher(ArrayAdapter $cache, int $cost): SymfonyPasswordHasher
    {
        $factory = new PasswordHasherFactory(['app' => ['algorithm' => 'bcrypt', 'cost' => $cost]]);

        return new SymfonyPasswordHasher($factory, $cache);
    }
}
