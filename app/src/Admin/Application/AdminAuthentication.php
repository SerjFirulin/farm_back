<?php

declare(strict_types=1);

namespace App\Admin\Application;

use App\Admin\Domain\AdminAccessTokenRepository;
use App\Admin\Domain\AdminRepository;
use App\Admin\Domain\Model\Admin;
use App\Admin\Domain\Model\AdminAccessToken;
use App\Shared\Application\Security\AccessTokenGenerator;
use App\Shared\Application\Security\InvalidCredentials;
use App\Shared\Application\Security\IssuedAccessToken;
use App\Shared\Application\Security\PasswordHasher;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class AdminAuthentication
{
    private \DateInterval $tokenTtl;

    public function __construct(
        private AdminRepository $admins,
        private AdminAccessTokenRepository $tokens,
        private PasswordHasher $passwordHasher,
        private AccessTokenGenerator $tokenGenerator,
        private ClockInterface $clock,
        #[Autowire(param: 'app.admin_access_token_ttl')]
        string $tokenTtl,
    ) {
        $this->tokenTtl = new \DateInterval($tokenTtl);
    }

    /**
     * @throws InvalidCredentials
     */
    public function login(string $email, #[\SensitiveParameter] string $plainPassword): IssuedAccessToken
    {
        $admin = $this->admins->findByEmail($email);
        $passwordHash = null === $admin ? $this->passwordHasher->dummyHash() : $admin->passwordHash();
        $passwordValid = $this->passwordHasher->verify($passwordHash, $plainPassword);

        if (null === $admin || !$passwordValid) {
            throw new InvalidCredentials();
        }

        $now = $this->clock->now();
        $plainToken = $this->tokenGenerator->generate();
        $expiresAt = $now->add($this->tokenTtl);

        $this->tokens->add(new AdminAccessToken($admin, $this->tokenGenerator->hash($plainToken), $expiresAt, $now));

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
}
