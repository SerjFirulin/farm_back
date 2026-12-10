<?php

declare(strict_types=1);

namespace App\User\Infrastructure\Security;

use App\Shared\Application\Security\AccessTokenGenerator;
use App\User\Domain\UserAccessTokenRepository;
use Psr\Clock\ClockInterface;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Core\Exception\DisabledException;
use Symfony\Component\Security\Http\AccessToken\AccessTokenHandlerInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;

final readonly class UserAccessTokenHandler implements AccessTokenHandlerInterface
{
    public function __construct(
        private UserAccessTokenRepository $tokens,
        private AccessTokenGenerator $tokenGenerator,
        private ClockInterface $clock,
    ) {
    }

    public function getUserBadgeFrom(#[\SensitiveParameter] string $accessToken): UserBadge
    {
        $token = $this->tokens->findByHash($this->tokenGenerator->hash($accessToken));

        if (null === $token || $token->isExpiredAt($this->clock->now())) {
            throw new BadCredentialsException('Invalid access token.');
        }

        $user = $token->user();

        if ($user->isBlocked()) {
            throw new DisabledException('User account is blocked.');
        }

        $identity = new AuthenticatedUser($user->id(), $token->id());

        return new UserBadge($identity->getUserIdentifier(), static fn (): AuthenticatedUser => $identity);
    }
}
