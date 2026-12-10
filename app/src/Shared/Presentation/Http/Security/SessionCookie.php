<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Http\Security;

use App\Shared\Application\Security\IssuedAccessToken;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * HttpOnly cookie that carries an access token for browsers. Issuing and clearing use
 * the same attributes, otherwise the browser keeps the cookie. Configured per API part
 * in services.yaml.
 */
final readonly class SessionCookie
{
    /**
     * @param Cookie::SAMESITE_LAX|Cookie::SAMESITE_STRICT $sameSite
     */
    public function __construct(
        private string $name,
        private string $path,
        private string $sameSite,
        private bool $secure,
    ) {
    }

    /**
     * A malformed cookie such as "name[]=x" is ignored: reading it through the input bag would end in 400.
     */
    public function valueFrom(Request $request): ?string
    {
        $value = $request->cookies->all()[$this->name] ?? null;

        if (!\is_string($value) || '' === $value) {
            return null;
        }

        return $value;
    }

    public function issueOn(Response $response, IssuedAccessToken $token): void
    {
        $response->headers->setCookie(Cookie::create(
            $this->name,
            $token->token,
            $token->expiresAt,
            $this->path,
            null,
            $this->secure,
            true,
            false,
            $this->sameSite,
        ));
    }

    public function clearOn(Response $response): void
    {
        $response->headers->clearCookie($this->name, $this->path, null, $this->secure, true, $this->sameSite);
    }
}
