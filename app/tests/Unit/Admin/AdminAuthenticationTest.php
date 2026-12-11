<?php

declare(strict_types=1);

namespace App\Tests\Unit\Admin;

use App\Admin\Application\AdminAuthentication;
use App\Admin\Domain\AdminAccessTokenRepository;
use App\Admin\Domain\AdminRepository;
use App\Admin\Domain\Model\Admin;
use App\Admin\Domain\Model\AdminRole;
use App\Shared\Application\Security\AccessTokenGenerator;
use App\Shared\Application\Security\InvalidCredentials;
use App\Shared\Application\Security\PasswordHasher;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;

final class AdminAuthenticationTest extends TestCase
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
        $admin = new Admin('admin@example.com', 'stored-hash', AdminRole::Administrator, new \DateTimeImmutable());
        $passwordHasher = $this->createMock(PasswordHasher::class);
        $passwordHasher->expects(self::never())->method('dummyHash');
        $passwordHasher->expects(self::once())->method('verify')->with('stored-hash', 'wrong')->willReturn(false);

        $this->expectException(InvalidCredentials::class);

        $this->authentication($admin, $passwordHasher)->login('admin@example.com', 'wrong');
    }

    private function authentication(?Admin $admin, PasswordHasher $passwordHasher): AdminAuthentication
    {
        $admins = $this->createStub(AdminRepository::class);
        $admins->method('findByEmail')->willReturn($admin);

        return new AdminAuthentication(
            $admins,
            $this->createStub(AdminAccessTokenRepository::class),
            $passwordHasher,
            new AccessTokenGenerator(),
            $this->createStub(ClockInterface::class),
            'PT12H',
        );
    }
}
