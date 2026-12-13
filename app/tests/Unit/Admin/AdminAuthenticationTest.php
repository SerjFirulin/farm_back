<?php

declare(strict_types=1);

namespace App\Tests\Unit\Admin;

use App\Admin\Application\AccountLimitedRecordLimit;
use App\Admin\Application\AdminAuthentication;
use App\Admin\Application\AdminSignInSource;
use App\Admin\Application\AdminTrustedDevices;
use App\Admin\Domain\AdminAccessTokenRepository;
use App\Admin\Domain\AdminRepository;
use App\Admin\Domain\AdminSignInFailureLog;
use App\Admin\Domain\Model\Admin;
use App\Admin\Domain\Model\AdminRole;
use App\Admin\Domain\Model\AdminSignInEndpoint;
use App\Shared\Application\Security\AccessTokenGenerator;
use App\Shared\Application\Security\InvalidCredentials;
use App\Shared\Application\Security\PasswordHasher;
use App\Shared\Application\Security\SignInThrottle;
use App\Tests\Support\InMemorySignInAttemptStore;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class AdminAuthenticationTest extends TestCase
{
    public function testUnknownEmailVerifiesPasswordAgainstDummyHash(): void
    {
        $passwordHasher = $this->createMock(PasswordHasher::class);
        $passwordHasher->expects(self::once())->method('dummyHash')->willReturn('dummy-hash');
        $passwordHasher->expects(self::once())->method('verify')->with('dummy-hash', 'password')->willReturn(false);

        $this->expectException(InvalidCredentials::class);

        $this->authentication(null, $passwordHasher)->login('nobody@example.com', 'password', self::source());
    }

    public function testExistingEmailVerifiesPasswordAgainstStoredHash(): void
    {
        $admin = new Admin('admin@example.com', 'stored-hash', AdminRole::Administrator, new \DateTimeImmutable());
        // A stored account has an id; the failed attempt is logged with it.
        new \ReflectionProperty(Admin::class, 'id')->setValue($admin, 7);
        $passwordHasher = $this->createMock(PasswordHasher::class);
        $passwordHasher->expects(self::never())->method('dummyHash');
        $passwordHasher->expects(self::once())->method('verify')->with('stored-hash', 'wrong')->willReturn(false);

        $this->expectException(InvalidCredentials::class);

        $this->authentication($admin, $passwordHasher)->login('admin@example.com', 'wrong', self::source());
    }

    private function authentication(?Admin $admin, PasswordHasher $passwordHasher): AdminAuthentication
    {
        $admins = $this->createStub(AdminRepository::class);
        $admins->method('findByEmail')->willReturn($admin);
        $clock = new MockClock();

        return new AdminAuthentication(
            $admins,
            $this->createStub(AdminAccessTokenRepository::class),
            $passwordHasher,
            new AccessTokenGenerator(),
            $clock,
            new SignInThrottle(new InMemorySignInAttemptStore(), $clock, 'admin', 10, 900, 30, 900, 'secret'),
            new SignInThrottle(new InMemorySignInAttemptStore(), $clock, 'admin_device', 10, 900, 30, 900, 'secret'),
            new AdminTrustedDevices($clock, 'secret'),
            $this->createStub(AdminSignInFailureLog::class),
            new AccountLimitedRecordLimit(new InMemorySignInAttemptStore(), $clock, 'secret'),
            'PT12H',
        );
    }

    private static function source(): AdminSignInSource
    {
        return new AdminSignInSource('203.0.113.1', AdminSignInEndpoint::Login);
    }
}
