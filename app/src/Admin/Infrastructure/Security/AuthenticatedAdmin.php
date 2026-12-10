<?php

declare(strict_types=1);

namespace App\Admin\Infrastructure\Security;

use App\Admin\Domain\Model\AdminRole;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Security identity of an administration panel user authenticated by an access token.
 * ROLE_ADMINISTRATOR inherits ROLE_EDITOR through security.role_hierarchy.
 */
final readonly class AuthenticatedAdmin implements UserInterface
{
    public const string ROLE_ADMINISTRATOR = 'ROLE_ADMINISTRATOR';
    public const string ROLE_EDITOR = 'ROLE_EDITOR';

    public function __construct(
        public int $adminId,
        public int $accessTokenId,
        public AdminRole $role,
    ) {
    }

    public function getRoles(): array
    {
        return match ($this->role) {
            AdminRole::Administrator => [self::ROLE_ADMINISTRATOR],
            AdminRole::Editor => [self::ROLE_EDITOR],
        };
    }

    public function getUserIdentifier(): string
    {
        return (string) $this->adminId;
    }
}
