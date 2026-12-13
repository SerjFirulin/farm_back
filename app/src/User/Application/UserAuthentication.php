<?php

declare(strict_types=1);

namespace App\User\Application;

use App\Shared\Application\Security\AccessTokenGenerator;
use App\Shared\Application\Security\InvalidCredentials;
use App\Shared\Application\Security\IssuedAccessToken;
use App\Shared\Application\Security\PasswordHasher;
use App\Shared\Application\Security\SignInThrottle;
use App\Shared\Application\Security\SignInThrottled;
use App\Shared\Application\Transaction\TransactionManager;
use App\User\Domain\Exception\UserBlocked;
use App\User\Domain\Model\User;
use App\User\Domain\Model\UserAccessToken;
use App\User\Domain\UserAccessTokenRepository;
use App\User\Domain\UserPasswordResetTokenRepository;
use App\User\Domain\UserRepository;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class UserAuthentication
{
    private \DateInterval $tokenTtl;

    public function __construct(
        private UserRepository $users,
        private UserAccessTokenRepository $tokens,
        private UserPasswordResetTokenRepository $resetTokens,
        private PasswordHasher $passwordHasher,
        private AccessTokenGenerator $tokenGenerator,
        private TransactionManager $transactions,
        private ClockInterface $clock,
        #[Autowire(service: 'app.security.user_sign_in_throttle')]
        private SignInThrottle $signInThrottle,
        #[Autowire(param: 'app.user_access_token_ttl')]
        string $tokenTtl,
    ) {
        $this->tokenTtl = new \DateInterval($tokenTtl);
    }

    /**
     * The delay after failed attempts is counted per entered email (T-092), so an unknown email behaves like an existing one.
     * Only a wrong password or an unknown email is a failure; a successful sign-in resets the counter.
     *
     * @throws InvalidCredentials
     * @throws UserBlocked
     * @throws SignInThrottled    the password is not checked then
     */
    public function login(string $email, #[\SensitiveParameter] string $plainPassword): IssuedAccessToken
    {
        $login = User::normalizeEmail($email);
        $attempt = $this->signInThrottle->begin($login);

        $user = $this->users->findByEmail($login);
        $passwordHash = null === $user ? $this->passwordHasher->dummyHash() : $user->passwordHash();
        $passwordValid = $this->passwordHasher->verify($passwordHash, $plainPassword);

        if (null === $user || !$passwordValid) {
            throw new InvalidCredentials();
        }

        if ($user->isBlocked()) {
            $this->signInThrottle->succeeded($login, $attempt);

            throw new UserBlocked();
        }

        $this->signInThrottle->reset($login);

        $now = $this->clock->now();
        $plainToken = $this->tokenGenerator->generate();
        $expiresAt = $now->add($this->tokenTtl);

        $this->tokens->add(new UserAccessToken($user, $this->tokenGenerator->hash($plainToken), $expiresAt, $now));

        return new IssuedAccessToken($plainToken, $expiresAt);
    }

    public function logout(int $tokenId): void
    {
        $token = $this->tokens->findById($tokenId);

        if (null !== $token) {
            $this->tokens->remove($token);
        }
    }

    /**
     * Revokes every other session and every password reset link of the user, the current token stays valid.
     *
     * @throws InvalidCredentials
     */
    public function changePassword(
        int $userId,
        int $currentTokenId,
        #[\SensitiveParameter] string $currentPassword,
        #[\SensitiveParameter] string $newPassword,
    ): void {
        $user = $this->getUser($userId);

        if (!$this->passwordHasher->verify($user->passwordHash(), $currentPassword)) {
            throw new InvalidCredentials();
        }

        $newHash = $this->passwordHasher->hash($newPassword);

        $this->transactions->transactional(function () use ($user, $newHash, $currentTokenId): void {
            $user->changePasswordHash($newHash, $this->clock->now());
            $this->tokens->removeAllOfUserExcept($user, $currentTokenId);
            $this->resetTokens->removeAllOfUser($user);
        });
    }

    /**
     * @return int number of removed tokens
     */
    public function removeExpiredTokens(): int
    {
        return $this->tokens->removeExpired($this->clock->now());
    }

    public function getUser(int $userId): User
    {
        return $this->users->findById($userId)
            ?? throw new \LogicException(\sprintf('Authenticated user "%d" does not exist.', $userId));
    }
}
