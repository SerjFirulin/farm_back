<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Http\Response;

use App\Shared\Application\Security\IssuedAccessToken;

final readonly class AccessTokenView
{
    public string $tokenType;

    public function __construct(
        #[\SensitiveParameter]
        public string $accessToken,
        public \DateTimeImmutable $expiresAt,
    ) {
        $this->tokenType = 'Bearer';
    }

    public static function fromIssued(IssuedAccessToken $token): self
    {
        return new self($token->token, $token->expiresAt);
    }
}
