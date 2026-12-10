<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Http\Security;

use Symfony\Component\HttpFoundation\Request;

/**
 * Cross-site request forgery rule for requests authenticated by a session cookie.
 *
 * A request carries the proof when it has the custom header (a foreign page cannot add it
 * without a CORS preflight, and CORS is disabled) and the browser did not mark it as sent
 * from another origin. Bearer clients do not need the proof.
 */
final class CsrfProtection
{
    public const string HEADER = 'X-CSRF-Protection';
    public const string ERROR_CODE = 'csrf_check_failed';
    public const string ERROR_MESSAGE = 'Cross-site request check failed.';

    private const string HEADER_VALUE = '1';
    private const string SAME_ORIGIN = 'same-origin';

    /**
     * An allow-list: every other method changes data and needs the proof.
     */
    private const array SAFE_METHODS = ['GET', 'HEAD', 'OPTIONS'];

    public function hasProof(Request $request): bool
    {
        if (self::HEADER_VALUE !== $request->headers->get(self::HEADER)) {
            return false;
        }

        $fetchSite = $request->headers->get('Sec-Fetch-Site');

        return null === $fetchSite || self::SAME_ORIGIN === $fetchSite;
    }

    public function allows(Request $request): bool
    {
        return \in_array($request->getMethod(), self::SAFE_METHODS, true) || $this->hasProof($request);
    }
}
