<?php

declare(strict_types=1);

namespace App\Admin\Application;

use App\Admin\Domain\Model\AdminSignInEndpoint;

/**
 * Where a sign-in attempt came from, for the log of failed attempts.
 */
final readonly class AdminSignInSource
{
    public function __construct(
        public string $clientIp,
        public AdminSignInEndpoint $endpoint,
    ) {
    }
}
