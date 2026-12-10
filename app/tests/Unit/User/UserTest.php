<?php

declare(strict_types=1);

namespace App\Tests\Unit\User;

use App\User\Domain\Model\User;
use App\User\Domain\Model\UserAccessToken;
use PHPUnit\Framework\TestCase;

final class UserTest extends TestCase
{
    public function testEmailIsNormalized(): void
    {
        $user = new User('  Player@Example.COM ', 'hash', new \DateTimeImmutable());

        self::assertSame('player@example.com', $user->email());
    }

    public function testNewUserIsNotBlocked(): void
    {
        self::assertFalse((new User('player@example.com', 'hash', new \DateTimeImmutable()))->isBlocked());
    }

    public function testTokenExpiresExactlyAtExpirationTime(): void
    {
        $expiresAt = new \DateTimeImmutable('2026-11-09 12:00:00');
        $token = new UserAccessToken(new User('player@example.com', 'hash', $expiresAt), 'hash', $expiresAt, $expiresAt);

        self::assertFalse($token->isExpiredAt($expiresAt->modify('-1 second')));
        self::assertTrue($token->isExpiredAt($expiresAt));
    }
}
