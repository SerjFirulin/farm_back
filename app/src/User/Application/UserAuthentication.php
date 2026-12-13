<?php

declare(strict_types=1);

namespace App\User\Application;

use App\Shared\Application\Security\AccessTokenGenerator;
use App\Shared\Application\Security\InvalidCredentials;
use App\Shared\Application\Security\IssuedAccessToken;
use App\Shared\Application\Security\PasswordHasher;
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
        #[Autowire(param: 'app.user_access_token_ttl')]
        string $tokenTtl,
    ) {
        $this->tokenTtl = new \DateInterval($tokenTtl);
    }

    /**
     * @throws InvalidCredentials
     * @throws UserBlocked
     */
    public function login(string $email, #[\SensitiveParameter] string $plainPassword): IssuedAccessToken
    {
        $user = $this->users->findByEmail($email);
        $passwordHash = null === $user ? $this->passwordHasher->dummyHash() : $user->passwordHash();
        $passwordValid = $this->passwordHasher->verify($passwordHash, $plainPassword);

        if (null === $user || !$passwordValid) {
            throw new InvalidCredentials();
        }

        if ($user->isBlocked()) {
            throw new UserBlocked();
        }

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
