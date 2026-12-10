<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Http\Security;

/**
 * The action requires the CSRF proof even when no session cookie is sent (sign-in, sign-out).
 */
#[\Attribute(\Attribute::TARGET_METHOD)]
final class RequireCsrfProtection
{
}
