<?php

declare(strict_types=1);

namespace App\Tests\Unit\User;

use App\Shared\Application\Security\AccessTokenGenerator;
use App\Shared\Application\Security\InvalidCredentials;
use App\Shared\Application\Security\PasswordHasher;
use App\Shared\Application\Transaction\TransactionManager;
use App\User\Application\UserAuthentication;
use App\User\Domain\Model\User;
use App\User\Domain\UserAccessTokenRepository;
use App\User\Domain\UserPasswordResetTokenRepository;
use App\User\Domain\UserRepository;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;

final class UserAuthenticationTest extends TestCase
{
    public function testUnknownEmailVerifiesPasswordAgainstDummyHash(): void
    {
        $passwordHasher = $this->createMock(PasswordHasher::class);
        $passwordHasher->expects(self::once())->method('dummyHash')->willReturn('dummy-hash');
        $passwordHasher->expects(self::once())->method('verify')->with('dummy-hash', 'password')->willReturn(false);

        $this->expectException(InvalidCredentials::class);

        $this->authentication(null, $passwordHasher)->login('nobody@example.com', 'password');
    }

    public function testExistingEmailVerifiesPasswordAgainstStoredHash(): void
    {
        $user = new User('player@example.com', 'stored-hash', new \DateTimeImmutable());
        $passwordHasher = $this->createMock(PasswordHasher::class);
        $passwordHasher->expects(self::never())->method('dummyHash');
        $passwordHasher->expects(self::once())->method('verify')->with('stored-hash', 'wrong')->willReturn(false);

        $this->expectException(InvalidCredentials::class);

        $this->authentication($user, $passwordHasher)->login('player@example.com', 'wrong');
    }

    private function authentication(?User $user, PasswordHasher $passwordHasher): UserAuthentication
    {
        $users = $this->createStub(UserRepository::class);
        $users->method('findByEmail')->willReturn($user);

        return new UserAuthentication(
            $users,
            $this->createStub(UserAccessTokenRepository::class),
            $this->createStub(UserPasswordResetTokenRepository::class),
            $passwordHasher,
            new AccessTokenGenerator(),
            $this->createStub(TransactionManager::class),
            $this->createStub(ClockInterface::class),
            'P30D',
        );
    }
}
