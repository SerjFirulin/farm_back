<?php

declare(strict_types=1);

namespace App\Tests\Functional\User;

use App\Tests\Functional\Catalog\CatalogAdminTestCase;
use Symfony\Component\BrowserKit\Cookie as BrowserCookie;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;

/**
 * Browser sign-in of site users by the HttpOnly cookie site_session (T-030).
 */
final class UserSessionCookieTest extends CatalogAdminTestCase
{
    private const string EMAIL = 'player@example.com';
    private const string PASSWORD = 'player-password';
    private const array CSRF = ['X-CSRF-Protection' => '1'];

    public function testSignInSetsHttpOnlyCookieWithoutTokenInBody(): void
    {
        $this->register(self::EMAIL);

        $this->signIn(self::EMAIL);

        self::assertResponseStatusCodeSame(204);
        self::assertSame('', (string) $this->client->getResponse()->getContent());
        self::assertResponseHeaderSame('Cache-Control', 'no-store, private');

        $cookie = $this->issuedCookie();
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', (string) $cookie->getValue());
        self::assertTrue($cookie->isHttpOnly());
        self::assertSame(Cookie::SAMESITE_LAX, $cookie->getSameSite());
        self::assertSame('/', $cookie->getPath());
        self::assertNull($cookie->getDomain());
        self::assertFalse($cookie->isSecure(), 'AUTH_COOKIE_SECURE=0 in the test environment.');
        self::assertEqualsWithDelta(30 * 24 * 3600, $cookie->getMaxAge(), 5);

        $expiresAt = $this->connection()->fetchOne('SELECT expires_at FROM user_access_tokens');
        self::assertIsString($expiresAt);
        self::assertSame((new \DateTimeImmutable($expiresAt))->getTimestamp(), $cookie->getExpiresTime(), 'Cookie lifetime equals token lifetime.');

        $this->request('GET', '/api/v1/auth/me');
        self::assertResponseIsSuccessful();
        self::assertSame(self::EMAIL, $this->data()['email']);
    }

    public function testFailedSignInSetsNoCookie(): void
    {
        $this->register(self::EMAIL);

        $this->signIn(self::EMAIL, 'wrong-password');
        self::assertResponseStatusCodeSame(401);
        self::assertSame('invalid_credentials', $this->errorCode());
        self::assertSame([], $this->client->getResponse()->headers->getCookies());
        self::assertResponseHeaderSame('Cache-Control', 'no-store, private', 'Errors of the session endpoints are not stored either.');

        $this->request('POST', '/api/v1/auth/session', ['email' => 'not-an-email'], headers: self::CSRF);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('validation_failed', $this->errorCode());
        self::assertSame([], $this->client->getResponse()->headers->getCookies());

        $this->connection()->executeStatement('UPDATE users SET is_blocked = TRUE');
        $this->signIn(self::EMAIL);
        self::assertResponseStatusCodeSame(403);
        self::assertSame('account_blocked', $this->errorCode());
        self::assertSame([], $this->client->getResponse()->headers->getCookies());
    }

    public function testSignInRequiresCsrfProofAndDoesNotSpendAttempts(): void
    {
        $this->register(self::EMAIL);
        $rejected = [[], ['X-CSRF-Protection' => '0'], [...self::CSRF, 'Sec-Fetch-Site' => 'cross-site'], [...self::CSRF, 'Sec-Fetch-Site' => 'same-site'], [...self::CSRF, 'Sec-Fetch-Site' => 'none']];

        foreach ($rejected as $headers) {
            $this->signIn(self::EMAIL, headers: $headers);
            self::assertResponseStatusCodeSame(403);
            self::assertSame('csrf_check_failed', $this->errorCode());
            self::assertSame([], $this->client->getResponse()->headers->getCookies());
        }

        for ($attempt = 1; $attempt <= 4; ++$attempt) {
            $this->signIn(self::EMAIL, 'wrong-password');
            self::assertResponseStatusCodeSame(401);
        }

        $this->signIn(self::EMAIL, headers: [...self::CSRF, 'Sec-Fetch-Site' => 'same-origin']);
        self::assertResponseStatusCodeSame(204);
    }

    public function testSignInDoesNotReadTheOldCookie(): void
    {
        $this->register(self::EMAIL);
        $this->register('second@example.com');
        $this->signIn(self::EMAIL);
        $first = (string) $this->issuedCookie()->getValue();

        $this->signIn('second@example.com');
        self::assertResponseStatusCodeSame(204);
        self::assertNotSame($first, $this->issuedCookie()->getValue(), 'A new random token is issued.');

        $this->request('GET', '/api/v1/auth/session');
        self::assertSame('second@example.com', $this->sessionUser()['email'] ?? null);
    }

    public function testSessionReportsSignedInUserOrGuest(): void
    {
        $this->request('GET', '/api/v1/auth/session');
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Cache-Control', 'no-store, private');
        self::assertSame(['user' => null], $this->data());

        $this->register(self::EMAIL);
        $this->signIn(self::EMAIL);

        $this->request('GET', '/api/v1/auth/session');
        self::assertResponseIsSuccessful();
        $user = $this->sessionUser();
        self::assertSame([1, self::EMAIL], [$user['id'] ?? null, $user['email'] ?? null]);
        self::assertArrayHasKey('created_at', $user);
        self::assertStringNotContainsString($this->cookieValue(), (string) $this->client->getResponse()->getContent());
    }

    public function testExpiredCookieActsAsGuest(): void
    {
        $this->register(self::EMAIL);
        $this->signIn(self::EMAIL);
        $this->connection()->executeStatement("UPDATE user_access_tokens SET expires_at = NOW() - INTERVAL '1 second'");

        $this->assertWorksAsGuest();
    }

    public function testRevokedCookieActsAsGuest(): void
    {
        $this->register(self::EMAIL);
        $this->signIn(self::EMAIL);
        $this->connection()->executeStatement('DELETE FROM user_access_tokens');

        $this->assertWorksAsGuest();
    }

    public function testUnknownCookieActsAsGuest(): void
    {
        $this->register(self::EMAIL);
        $this->setCookie(str_repeat('a', 64));

        $this->assertWorksAsGuest();
    }

    public function testMalformedCookieActsAsGuest(): void
    {
        $this->register(self::EMAIL);
        $this->setCookie('not a token "quoted"');

        $this->assertWorksAsGuest();
    }

    public function testCookieOfBlockedUserActsAsGuest(): void
    {
        $this->register(self::EMAIL);
        $this->signIn(self::EMAIL);
        $this->connection()->executeStatement('UPDATE users SET is_blocked = TRUE');

        $this->request('GET', '/api/v1/auth/me');
        self::assertResponseStatusCodeSame(401);
        self::assertSame('unauthorized', $this->errorCode());

        $this->request('GET', '/api/v1/auth/session');
        self::assertSame(['user' => null], $this->data());

        $this->request('GET', '/api/v1/news');
        self::assertResponseIsSuccessful();
    }

    public function testArrayCookieIsIgnored(): void
    {
        $request = Request::create('/api/v1/auth/session', cookies: ['site_session' => ['x']], server: ['HTTP_ACCEPT' => 'application/json']);

        $response = $this->client->getKernel()->handle($request);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['data' => ['user' => null]], json_decode((string) $response->getContent(), true, flags: \JSON_THROW_ON_ERROR));
    }

    public function testSignOutRevokesTokenAndRemovesCookie(): void
    {
        $this->register(self::EMAIL);
        $other = $this->bearerToken(self::EMAIL);
        $this->signIn(self::EMAIL);
        $value = $this->cookieValue();

        $this->request('DELETE', '/api/v1/auth/session', headers: self::CSRF);

        self::assertResponseStatusCodeSame(204);
        self::assertResponseHeaderSame('Cache-Control', 'no-store, private');
        $cleared = $this->issuedCookie();
        self::assertTrue($cleared->isCleared());
        self::assertSame(['/', true, Cookie::SAMESITE_LAX, false], [$cleared->getPath(), $cleared->isHttpOnly(), $cleared->getSameSite(), $cleared->isSecure()]);

        $this->request('GET', '/api/v1/auth/me', token: $value);
        self::assertResponseStatusCodeSame(401, 'The token itself is revoked, not only the cookie.');

        $this->setCookie($value);
        $this->request('GET', '/api/v1/auth/me');
        self::assertResponseStatusCodeSame(401);

        $this->request('GET', '/api/v1/auth/me', token: $other);
        self::assertResponseIsSuccessful('Other sessions stay.');

        $this->request('DELETE', '/api/v1/auth/session', headers: self::CSRF);
        self::assertResponseStatusCodeSame(204, 'Signing out with a revoked cookie is a normal sign-out.');

        $this->client->getCookieJar()->clear();
        $this->request('DELETE', '/api/v1/auth/session', headers: self::CSRF);
        self::assertResponseStatusCodeSame(204);
    }

    public function testSignOutRequiresCsrfProof(): void
    {
        $this->register(self::EMAIL);
        $this->signIn(self::EMAIL);

        $this->request('DELETE', '/api/v1/auth/session');
        self::assertResponseStatusCodeSame(403);
        self::assertSame('csrf_check_failed', $this->errorCode());
        self::assertSame([], $this->client->getResponse()->headers->getCookies());

        $this->request('DELETE', '/api/v1/auth/session', headers: [...self::CSRF, 'Sec-Fetch-Site' => 'cross-site']);
        self::assertResponseStatusCodeSame(403);

        $this->request('GET', '/api/v1/auth/me');
        self::assertResponseIsSuccessful('The session stays.');
    }

    public function testSignOutKeepsCookieWhenDatabaseFails(): void
    {
        $this->register(self::EMAIL);
        $this->signIn(self::EMAIL);

        $this->connection()->executeStatement('ALTER TABLE user_access_tokens RENAME TO user_access_tokens_unavailable');

        try {
            $this->request('DELETE', '/api/v1/auth/session', headers: self::CSRF);
        } finally {
            $this->connection()->executeStatement('ALTER TABLE user_access_tokens_unavailable RENAME TO user_access_tokens');
        }

        self::assertResponseStatusCodeSame(500);
        self::assertSame([], $this->client->getResponse()->headers->getCookies());

        $this->request('GET', '/api/v1/auth/me');
        self::assertResponseIsSuccessful('The session still works once the database is back.');
    }

    public function testProtectedRequestsByCookieRequireCsrfProof(): void
    {
        $newsId = $this->publishedNews();
        $this->register(self::EMAIL);
        $this->signIn(self::EMAIL);
        $password = ['current_password' => self::PASSWORD, 'new_password' => 'new-secret-password'];

        $rejected = [[], [...self::CSRF, 'Sec-Fetch-Site' => 'cross-site'], [...self::CSRF, 'Sec-Fetch-Site' => 'same-site'], ['Authorization' => 'Basic eDp4'], ['Authorization' => 'Bearer ']];

        foreach ($rejected as $headers) {
            $this->request('POST', '/api/v1/news/'.$newsId.'/like', headers: $headers);
            self::assertResponseStatusCodeSame(403);
            self::assertSame('csrf_check_failed', $this->errorCode());

            $this->request('POST', '/api/v1/auth/password', $password, headers: $headers);
            self::assertResponseStatusCodeSame(403);
        }

        self::assertSame(0, $this->connection()->fetchOne('SELECT COUNT(*) FROM news_likes'));

        $this->request('GET', '/api/v1/auth/me');
        self::assertResponseIsSuccessful('A rejected request does not end the session.');

        $this->request('POST', '/api/v1/news/'.$newsId.'/like', headers: self::CSRF);
        self::assertResponseIsSuccessful();
        self::assertSame(['likes_count' => 1, 'liked' => true], $this->data());

        $this->request('POST', '/api/v1/auth/password', $password, headers: [...self::CSRF, 'Sec-Fetch-Site' => 'same-origin']);
        self::assertResponseStatusCodeSame(204);
    }

    public function testPublicWritesWithCookieWithoutCsrfProofWorkAsGuest(): void
    {
        $this->register(self::EMAIL);
        $this->signIn(self::EMAIL);

        $this->request('POST', '/api/v1/feedback', ['email' => self::EMAIL, 'subject' => 'Subject', 'message' => 'Message']);
        self::assertResponseStatusCodeSame(202);

        $this->request('POST', '/api/v1/auth/register', ['email' => 'second@example.com', 'password' => self::PASSWORD]);
        self::assertResponseStatusCodeSame(201);
    }

    public function testLikedFlagFollowsCookie(): void
    {
        $newsId = $this->publishedNews();
        $this->register(self::EMAIL);
        $this->signIn(self::EMAIL);
        $this->request('POST', '/api/v1/news/'.$newsId.'/like', headers: self::CSRF);
        self::assertResponseIsSuccessful();

        $this->request('GET', '/api/v1/news/'.$newsId);
        self::assertTrue($this->data()['liked']);
        $this->request('GET', '/api/v1/news');
        self::assertSame([true], array_column($this->data(), 'liked'));

        $this->setCookie(str_repeat('b', 64));
        $this->request('GET', '/api/v1/news/'.$newsId);
        self::assertResponseIsSuccessful();
        self::assertFalse($this->data()['liked']);
    }

    public function testBearerTokenWinsOverCookie(): void
    {
        $this->register(self::EMAIL);
        $this->register('second@example.com');
        $bearer = $this->bearerToken('second@example.com');
        $this->signIn(self::EMAIL);

        $this->request('GET', '/api/v1/auth/me', token: $bearer);
        self::assertSame('second@example.com', $this->data()['email']);

        $this->request('POST', '/api/v1/auth/password', ['current_password' => self::PASSWORD, 'new_password' => 'new-secret-password'], $bearer);
        self::assertResponseStatusCodeSame(204, 'Bearer requests do not need the CSRF proof.');

        $this->request('GET', '/api/v1/auth/me', token: str_repeat('c', 64));
        self::assertResponseStatusCodeSame(401);
        self::assertSame('invalid_token', $this->errorCode(), 'An invalid Bearer token is not replaced by the cookie.');
    }

    public function testUserCookieIsNotAcceptedByAdminApi(): void
    {
        $this->register(self::EMAIL);
        $this->signIn(self::EMAIL);
        $this->setCookie($this->cookieValue(), 'admin_session', '/api/v1/admin');

        $this->request('GET', '/api/v1/admin/auth/me');

        self::assertResponseStatusCodeSame(401);
        self::assertSame('unauthorized', $this->errorCode());
    }

    public function testSignInSharesAttemptCounterWithLogin(): void
    {
        for ($attempt = 1; $attempt <= 3; ++$attempt) {
            $this->request('POST', '/api/v1/auth/login', ['email' => self::EMAIL, 'password' => 'wrong-password']);
            self::assertResponseStatusCodeSame(401);
        }

        for ($attempt = 1; $attempt <= 2; ++$attempt) {
            $this->signIn(self::EMAIL, 'wrong-password');
            self::assertResponseStatusCodeSame(401);
        }

        $this->signIn(self::EMAIL, 'wrong-password');
        self::assertResponseStatusCodeSame(429);
        self::assertSame('too_many_requests', $this->errorCode());
        self::assertResponseHasHeader('Retry-After');

        $this->request('POST', '/api/v1/auth/login', ['email' => self::EMAIL, 'password' => 'wrong-password']);
        self::assertResponseStatusCodeSame(429);
    }

    public function testAttemptCounterIsPerClient(): void
    {
        $this->exhaustSignInAttempts('203.0.113.1');

        $this->signInFrom('203.0.113.1');
        self::assertResponseStatusCodeSame(429);

        $this->signInFrom('203.0.113.2');
        self::assertResponseStatusCodeSame(401, 'Another IP has its own counter.');
    }

    public function testIpv6ClientsAreCountedByNetwork(): void
    {
        $this->exhaustSignInAttempts('2001:db8:1:1::1');

        $this->signInFrom('2001:db8:1:1::ffff');
        self::assertResponseStatusCodeSame(429, 'The same /64 network shares the counter.');

        $this->signInFrom('2001:db8:1:2::1');
        self::assertResponseStatusCodeSame(401);
    }

    public function testCorsIsNotEnabled(): void
    {
        foreach (['/api/v1/auth/session', '/api/v1/auth/password', '/api/v1/admin/news'] as $uri) {
            $this->client->request('OPTIONS', $uri, server: [
                'HTTP_ORIGIN' => 'https://evil.example',
                'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
                'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'x-csrf-protection',
            ]);

            $headers = array_keys($this->client->getResponse()->headers->all());
            self::assertSame([], array_values(array_filter($headers, static fn (string $name): bool => str_starts_with($name, 'access-control-'))), $uri);
        }
    }

    private function assertWorksAsGuest(): void
    {
        $this->request('GET', '/api/v1/news');
        self::assertResponseIsSuccessful();

        $this->request('GET', '/api/v1/games');
        self::assertResponseIsSuccessful();

        $this->request('GET', '/api/v1/auth/me');
        self::assertResponseStatusCodeSame(401);
        self::assertSame('unauthorized', $this->errorCode());

        $this->request('GET', '/api/v1/auth/session');
        self::assertResponseIsSuccessful();
        self::assertSame(['user' => null], $this->data());

        $this->request('POST', '/api/v1/feedback', ['email' => self::EMAIL, 'subject' => 'Subject', 'message' => 'Message'], headers: self::CSRF);
        self::assertResponseStatusCodeSame(202);

        $this->request('POST', '/api/v1/auth/register', ['email' => 'second@example.com', 'password' => self::PASSWORD], headers: self::CSRF);
        self::assertResponseStatusCodeSame(201);

        $this->signIn(self::EMAIL);
        self::assertResponseStatusCodeSame(204, 'Sign-in works with the first attempt.');
        $this->request('GET', '/api/v1/auth/me');
        self::assertResponseIsSuccessful();
    }

    private function exhaustSignInAttempts(string $ip): void
    {
        for ($attempt = 1; $attempt <= 5; ++$attempt) {
            $this->signInFrom($ip);
            self::assertResponseStatusCodeSame(401);
        }
    }

    private function signInFrom(string $ip): void
    {
        $this->client->request('POST', '/api/v1/auth/session', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_CSRF_PROTECTION' => '1',
            'REMOTE_ADDR' => $ip,
        ], content: json_encode(['email' => self::EMAIL, 'password' => 'wrong-password'], \JSON_THROW_ON_ERROR));
    }

    /**
     * @param array<string, string> $headers
     */
    private function signIn(string $email, string $password = self::PASSWORD, array $headers = self::CSRF): void
    {
        $this->request('POST', '/api/v1/auth/session', ['email' => $email, 'password' => $password], headers: $headers);
    }

    private function register(string $email): void
    {
        $this->request('POST', '/api/v1/auth/register', ['email' => $email, 'password' => self::PASSWORD]);
        self::assertResponseStatusCodeSame(201);
    }

    private function bearerToken(string $email): string
    {
        $this->request('POST', '/api/v1/auth/login', ['email' => $email, 'password' => self::PASSWORD]);
        self::assertResponseIsSuccessful();

        return $this->stringAt($this->data(), 'access_token');
    }

    private function issuedCookie(): Cookie
    {
        $cookies = $this->client->getResponse()->headers->getCookies();
        self::assertCount(1, $cookies);
        self::assertSame('site_session', $cookies[0]->getName());

        return $cookies[0];
    }

    private function cookieValue(): string
    {
        $cookie = $this->client->getCookieJar()->get('site_session', '/', 'localhost');
        self::assertNotNull($cookie);

        return $cookie->getValue();
    }

    private function setCookie(string $value, string $name = 'site_session', string $path = '/'): void
    {
        $this->client->getCookieJar()->clear();
        $this->client->getCookieJar()->set(new BrowserCookie($name, $value, null, $path, 'localhost'));
    }

    /**
     * @return array<mixed>
     */
    private function sessionUser(): array
    {
        $user = $this->data()['user'] ?? null;
        self::assertIsArray($user);

        return $user;
    }

    private function publishedNews(): int
    {
        $this->admin('POST', '/api/v1/admin/news', [
            'title' => ['ru' => 'Новость', 'en' => 'News'],
            'short_description' => ['ru' => 'Кратко', 'en' => 'Short'],
            'content' => ['ru' => 'Текст', 'en' => 'Text'],
            'status' => 'published',
        ]);
        self::assertResponseStatusCodeSame(201);

        return $this->intAt($this->data(), 'id');
    }
}
