<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Http;

use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Request;

/**
 * Rate limiter key shared by several actions of one client, e.g. both sign-in endpoints.
 *
 * #[RateLimit] evaluates only an Expression; a plain string key is taken literally and
 * would make one counter for everybody. The client is identified the same way as
 * Symfony's default key: the IP address, the /64 network for IPv6.
 */
final class ClientRateLimitKey
{
    public static function of(Request $request, string $scope): string
    {
        $ip = $request->getClientIp() ?? 'unknown';

        $client = false !== filter_var($ip, \FILTER_VALIDATE_IP, \FILTER_FLAG_IPV6)
            ? IpUtils::anonymize($ip, 0, 8)
            : $ip;

        return $client.'~'.$scope;
    }
}
