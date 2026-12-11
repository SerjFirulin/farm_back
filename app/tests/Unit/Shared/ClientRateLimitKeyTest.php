<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared;

use App\Shared\Presentation\Http\ClientRateLimitKey;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class ClientRateLimitKeyTest extends TestCase
{
    public function testIpv4ClientIsCountedByAddress(): void
    {
        self::assertSame('203.0.113.1~login', ClientRateLimitKey::of($this->requestFrom('203.0.113.1'), 'login'));
        self::assertNotSame(
            ClientRateLimitKey::of($this->requestFrom('203.0.113.1'), 'login'),
            ClientRateLimitKey::of($this->requestFrom('203.0.113.2'), 'login'),
        );
    }

    public function testScopesDoNotShareCounters(): void
    {
        $request = $this->requestFrom('203.0.113.1');

        self::assertNotSame(ClientRateLimitKey::of($request, 'login'), ClientRateLimitKey::of($request, 'likes'));
    }

    public function testIpv6ClientsOfOneNetworkShareKey(): void
    {
        $first = ClientRateLimitKey::of($this->requestFrom('2001:db8:1:1::1'), 'login');
        $second = ClientRateLimitKey::of($this->requestFrom('2001:db8:1:1:ffff:ffff:ffff:ffff'), 'login');
        $other = ClientRateLimitKey::of($this->requestFrom('2001:db8:1:2::1'), 'login');

        self::assertSame($first, $second);
        self::assertNotSame($first, $other);
        self::assertStringEndsWith('~login', $first);
    }

    public function testUnknownClientHasOwnKey(): void
    {
        $request = Request::create('/');
        $request->server->remove('REMOTE_ADDR');

        self::assertSame('unknown~login', ClientRateLimitKey::of($request, 'login'));
    }

    private function requestFrom(string $ip): Request
    {
        return Request::create('/', server: ['REMOTE_ADDR' => $ip]);
    }
}
