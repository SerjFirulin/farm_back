<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared;

use App\Shared\Application\Security\IssuedAccessToken;
use App\Shared\Presentation\Http\Security\SessionCookie;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class SessionCookieTest extends TestCase
{
    public function testSecureCookieWhenEnabled(): void
    {
        $response = new Response();
        $expiresAt = new \DateTimeImmutable('+30 days');

        (new SessionCookie('site_session', '/', 'lax', true))->issueOn($response, new IssuedAccessToken(str_repeat('a', 64), $expiresAt));

        $header = (string) $response->headers->get('Set-Cookie');
        self::assertStringStartsWith('site_session='.str_repeat('a', 64).'; expires=', $header);
        self::assertStringContainsString('; path=/; secure; httponly; samesite=lax', $header);
        self::assertStringNotContainsString('domain=', $header);
    }

    public function testClearingUsesTheSameAttributes(): void
    {
        $response = new Response();

        (new SessionCookie('admin_session', '/api/v1/admin', 'strict', true))->clearOn($response);

        $header = (string) $response->headers->get('Set-Cookie');
        self::assertStringStartsWith('admin_session=deleted; expires=', $header);
        self::assertStringContainsString('; Max-Age=0; path=/api/v1/admin; secure; httponly; samesite=strict', $header);
    }

    public function testOnlyStringValueIsRead(): void
    {
        $cookie = new SessionCookie('site_session', '/', 'lax', false);

        self::assertSame('value', $cookie->valueFrom(Request::create('/', cookies: ['site_session' => 'value'])));
        self::assertNull($cookie->valueFrom(Request::create('/', cookies: ['site_session' => ['value']])));
        self::assertNull($cookie->valueFrom(Request::create('/', cookies: ['site_session' => ''])));
        self::assertNull($cookie->valueFrom(Request::create('/', cookies: ['user_token' => 'value'])), 'The old cookie name is not read.');
    }
}
