<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared;

use App\Shared\Application\Cache\CacheLifetime;
use PHPUnit\Framework\TestCase;

final class CacheLifetimeTest extends TestCase
{
    public function testNearestChangeLimitsLifetime(): void
    {
        $now = new \DateTimeImmutable('2026-12-10 12:00:00');

        self::assertSame(3600, CacheLifetime::until(3600, $now));
        self::assertSame(3600, CacheLifetime::until(3600, $now, null, $now->modify('+2 hours')));
        self::assertSame(60, CacheLifetime::until(3600, $now, $now->modify('+10 minutes'), null, $now->modify('+1 minute')));
        self::assertSame(1, CacheLifetime::until(3600, $now, $now));
    }
}
