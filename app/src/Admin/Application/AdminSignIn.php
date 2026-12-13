<?php

declare(strict_types=1);

namespace App\Admin\Application;

use App\Shared\Application\Security\IssuedAccessToken;

/**
 * Result of a successful sign-in: the access token and a fresh trusted device token for this browser.
 */
final readonly class AdminSignIn
{
    public function __construct(
        public IssuedAccessToken $accessToken,
        public IssuedTrustedDevice $trustedDevice,
    ) {
    }
}
