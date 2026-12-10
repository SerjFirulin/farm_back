<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared;

use App\Shared\Application\Security\AccessTokenGenerator;
use PHPUnit\Framework\TestCase;

final class AccessTokenGeneratorTest extends TestCase
{
    public function testGeneratesDistinctHexTokens(): void
    {
        $generator = new AccessTokenGenerator();

        $first = $generator->generate();
        $second = $generator->generate();

        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $first);
        self::assertNotSame($first, $second);
    }

    public function testHashIsStableAndDiffersFromToken(): void
    {
        $generator = new AccessTokenGenerator();
        $token = $generator->generate();

        self::assertSame($generator->hash($token), $generator->hash($token));
        self::assertNotSame($token, $generator->hash($token));
    }
}
