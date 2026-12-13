<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Http\Security;

use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * HttpOnly cookie of a trusted device (T-079): not a session, it only softens the sign-in delay of its account.
 * It is set on successful sign-in only and is never cleared by the API: sign-out keeps it on purpose.
 * Configured per API part in services.yaml.
 */
final readonly class TrustedDeviceCookie
{
    /**
     * Values longer than this are not tokens of ours and are not even parsed.
     */
    private const int MAX_LENGTH = 256;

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

        if (!\is_string($value) || '' === $value || \strlen($value) > self::MAX_LENGTH) {
            return null;
        }

        return $value;
    }

    public function issueOn(Response $response, #[\SensitiveParameter] string $value, \DateTimeImmutable $expiresAt): void
    {
        $response->headers->setCookie(Cookie::create(
            $this->name,
            $value,
            $expiresAt,
            $this->path,
            null,
            $this->secure,
            true,
            false,
            $this->sameSite,
        ));
    }
}
