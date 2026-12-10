<?php

declare(strict_types=1);

namespace App\Admin\Infrastructure\Security;

use App\Admin\Domain\AdminAccessTokenRepository;
use App\Shared\Application\Security\AccessTokenGenerator;
use Psr\Clock\ClockInterface;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Http\AccessToken\AccessTokenHandlerInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;

final readonly class AdminAccessTokenHandler implements AccessTokenHandlerInterface
{
    public function __construct(
        private AdminAccessTokenRepository $tokens,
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

        $admin = $token->admin();
        $identity = new AuthenticatedAdmin($admin->id(), $token->id(), $admin->role());

        return new UserBadge($identity->getUserIdentifier(), static fn (): AuthenticatedAdmin => $identity);
    }
}
