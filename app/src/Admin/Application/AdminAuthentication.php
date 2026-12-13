<?php

declare(strict_types=1);

namespace App\Admin\Application;

use App\Admin\Domain\AdminAccessTokenRepository;
use App\Admin\Domain\AdminRepository;
use App\Admin\Domain\AdminSignInFailureLog;
use App\Admin\Domain\Model\Admin;
use App\Admin\Domain\Model\AdminAccessToken;
use App\Admin\Domain\Model\AdminSignInFailure;
use App\Admin\Domain\Model\AdminSignInFailureReason;
use App\Shared\Application\Security\AccessTokenGenerator;
use App\Shared\Application\Security\InvalidCredentials;
use App\Shared\Application\Security\IssuedAccessToken;
use App\Shared\Application\Security\PasswordHasher;
use App\Shared\Application\Security\SignInThrottle;
use App\Shared\Application\Security\SignInThrottled;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class AdminAuthentication
{
    private const int LOGGED_EMAIL_LENGTH = 180;

    private const int LOGGED_IP_LENGTH = 45;

    private \DateInterval $tokenTtl;

    public function __construct(
        private AdminRepository $admins,
        private AdminAccessTokenRepository $tokens,
        private PasswordHasher $passwordHasher,
        private AccessTokenGenerator $tokenGenerator,
        private ClockInterface $clock,
        #[Autowire(service: 'app.security.admin_sign_in_throttle')]
        private SignInThrottle $accountThrottle,
        #[Autowire(service: 'app.security.admin_device_sign_in_throttle')]
        private SignInThrottle $deviceThrottle,
        private AdminTrustedDevices $trustedDevices,
        private AdminSignInFailureLog $failureLog,
        private AccountLimitedRecordLimit $accountLimitedRecordLimit,
        #[Autowire(param: 'app.admin_access_token_ttl')]
        string $tokenTtl,
    ) {
        $this->tokenTtl = new \DateInterval($tokenTtl);
    }

    /**
     * The delay after failed attempts is counted per entered email, so an unknown email behaves like an existing one.
     * With a valid trusted device token of the account the attempt is counted per device instead
     * and the account delay does not apply. A success never changes the account counter, so outsiders cannot see it.
     * Rejections by the account delay are logged at most once a minute per login.
     *
     * @param string|null $trustedDevice token from an earlier successful sign-in; an invalid one is ignored
     *
     * @throws InvalidCredentials
     * @throws SignInThrottled    the password is not checked then
     */
    public function login(
        string $email,
        #[\SensitiveParameter] string $plainPassword,
        AdminSignInSource $source,
        #[\SensitiveParameter] ?string $trustedDevice = null,
    ): AdminSignIn {
        $login = Admin::normalizeEmail($email);
        $admin = $this->admins->findByEmail($login);
        $deviceId = $this->trustedDevices->deviceOf($trustedDevice, $admin);
        $onDevice = null !== $admin && null !== $deviceId;
        $throttle = $onDevice ? $this->deviceThrottle : $this->accountThrottle;
        $throttleKey = $onDevice ? $admin->id().':'.$deviceId : $login;

        try {
            $attempt = $throttle->begin($throttleKey);
        } catch (SignInThrottled $exception) {
            if ($onDevice) {
                $this->recordFailure(AdminSignInFailureReason::DeviceLimited, $login, $admin, $source, true);
            } elseif ($this->accountLimitedRecordLimit->allowsRecord($login)) {
                $this->recordFailure(AdminSignInFailureReason::AccountLimited, $login, $admin, $source, false);
            }

            throw $exception;
        }

        $passwordHash = null === $admin ? $this->passwordHasher->dummyHash() : $admin->passwordHash();
        $passwordValid = $this->passwordHasher->verify($passwordHash, $plainPassword);

        if (null === $admin || !$passwordValid) {
            $this->recordFailure(AdminSignInFailureReason::InvalidCredentials, $login, $admin, $source, $onDevice);

            throw new InvalidCredentials();
        }

        if ($onDevice) {
            $this->deviceThrottle->reset($throttleKey);
        } else {
            $this->accountThrottle->succeeded($throttleKey, $attempt);
        }

        $now = $this->clock->now();
        $plainToken = $this->tokenGenerator->generate();
        $expiresAt = $now->add($this->tokenTtl);

        $this->tokens->add(new AdminAccessToken($admin, $this->tokenGenerator->hash($plainToken), $expiresAt, $now));

        return new AdminSignIn(
            new IssuedAccessToken($plainToken, $expiresAt),
            $this->trustedDevices->issue($admin, $deviceId),
        );
    }

    public function logout(int $tokenId): void
    {
        $token = $this->tokens->findById($tokenId);

        if (null !== $token) {
            $this->tokens->remove($token);
        }
    }

    /**
     * @return int number of removed tokens
     */
    public function removeExpiredTokens(): int
    {
        return $this->tokens->removeExpired($this->clock->now());
    }

    public function getAdmin(int $adminId): Admin
    {
        return $this->admins->findById($adminId)
            ?? throw new \LogicException(\sprintf('Authenticated admin "%d" does not exist.', $adminId));
    }

    /**
     * Input that does not look like an email is not stored: people often type the password into the login field.
     */
    private function recordFailure(
        AdminSignInFailureReason $reason,
        string $login,
        ?Admin $admin,
        AdminSignInSource $source,
        bool $trustedDevice,
    ): void {
        $email = false !== filter_var($login, \FILTER_VALIDATE_EMAIL) ? mb_substr($login, 0, self::LOGGED_EMAIL_LENGTH) : null;

        $this->failureLog->record(new AdminSignInFailure(
            $reason,
            $admin?->id(),
            $email,
            mb_substr($source->clientIp, 0, self::LOGGED_IP_LENGTH),
            $source->endpoint,
            $this->clock->now(),
            $trustedDevice,
        ));
    }
}
