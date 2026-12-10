<?php

declare(strict_types=1);

namespace App\User\Infrastructure\Security;

use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Security identity of a site user authenticated by an access token.
 */
final readonly class AuthenticatedUser implements UserInterface
{
    public const string ROLE = 'ROLE_USER';

    public function __construct(
        public int $userId,
        public int $accessTokenId,
    ) {
    }

    public function getRoles(): array
    {
        return [self::ROLE];
    }

    public function getUserIdentifier(): string
    {
        return (string) $this->userId;
    }
}
