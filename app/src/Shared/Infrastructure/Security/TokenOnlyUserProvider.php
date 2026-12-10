<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Security;

use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/**
 * Firewalls require a user provider, but the API firewalls are stateless and
 * their access token handlers load the identity through the UserBadge loader.
 * This provider is therefore never asked to load or refresh a user.
 *
 * @implements UserProviderInterface<UserInterface>
 */
final class TokenOnlyUserProvider implements UserProviderInterface
{
    public function refreshUser(UserInterface $user): UserInterface
    {
        throw new UnsupportedUserException('API firewalls are stateless.');
    }

    public function supportsClass(string $class): bool
    {
        return false;
    }

    public function loadUserByIdentifier(string $identifier): UserInterface
    {
        throw new UserNotFoundException('Users are loaded by access token only.');
    }
}
