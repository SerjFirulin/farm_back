<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Tests\Functional\Catalog\CatalogAdminTestCase;
use Symfony\Component\BrowserKit\Cookie as BrowserCookie;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Browser sign-in of administrators by the HttpOnly cookie admin_session (T-030).
 * The parent creates the editor editor@example.com.
 */
final class AdminSessionCookieTest extends CatalogAdminTestCase
{
    private const string EDITOR = 'editor@example.com';
    private const string PASSWORD = 'admin-password';
    private const array CSRF = ['X-CSRF-Protection' => '1'];

    /** 1x1 transparent PNG. */
    private const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    public function testSignInSetsStrictCookieForAdminApiOnly(): void
    {
        $this->signIn(self::EDITOR);

        self::assertResponseStatusCodeSame(204);
        self::assertSame('', (string) $this->client->getResponse()->getContent());
        self::assertResponseHeaderSame('Cache-Control', 'no-store, private');

        $cookie = $this->issuedCookie();
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', (string) $cookie->getValue());
        self::assertTrue($cookie->isHttpOnly());
        self::assertSame(Cookie::SAMESITE_STRICT, $cookie->getSameSite());
        self::assertSame('/api/v1/admin', $cookie->getPath());
        self::assertNull($cookie->getDomain());
        self::assertFalse($cookie->isSecure());
        self::assertEqualsWithDelta(12 * 3600, $cookie->getMaxAge(), 5);

        $expiresAt = $this->connection()->fetchOne('SELECT MAX(expires_at) FROM admin_access_tokens');
        self::assertIsString($expiresAt);
        self::assertSame((new \DateTimeImmutable($expiresAt))->getTimestamp(), $cookie->getExpiresTime());

        $this->request('GET', '/api/v1/admin/auth/me');
        self::assertResponseIsSuccessful();
        self::assertSame(['editor@example.com', 'editor'], [$this->data()['email'], $this->data()['role']]);

        $this->request('GET', '/api/v1/auth/session');
        self::assertSame(['user' => null], $this->data(), 'The admin cookie is not a site session.');
    }

    public function testFailedSignInSetsNoCookie(): void
    {
        $this->signIn(self::EDITOR, 'wrong-password');
        self::assertResponseStatusCodeSame(401);
        self::assertSame('invalid_credentials', $this->errorCode());
        self::assertSame([], $this->client->getResponse()->headers->getCookies());

        $this->signIn(self::EDITOR, headers: []);
        self::assertResponseStatusCodeSame(403);
        self::assertSame('csrf_check_failed', $this->errorCode());
        self::assertSame([], $this->client->getResponse()->headers->getCookies());
        self::assertResponseHeaderSame('Cache-Control', 'no-store, private');
    }

    public function testUnusableCookieOnAdminApi(): void
    {
        $this->setCookie(str_repeat('a', 64));
        $this->request('GET', '/api/v1/admin/auth/me');
        self::assertResponseStatusCodeSame(401);
        self::assertSame('unauthorized', $this->errorCode());

        $this->signIn(self::EDITOR);
        self::assertResponseStatusCodeSame(204, 'Sign-in works with the first attempt.');

        $this->connection()->executeStatement("UPDATE admin_access_tokens SET expires_at = NOW() - INTERVAL '1 second'");
        $this->request('GET', '/api/v1/admin/auth/me');
        self::assertResponseStatusCodeSame(401);
        self::assertSame('unauthorized', $this->errorCode());
    }

    public function testAdminCookieIsNotAcceptedBySiteApi(): void
    {
        $this->signIn(self::EDITOR);
        $value = $this->cookieValue();
        $this->setCookie($value, 'site_session', '/');

        $this->request('GET', '/api/v1/auth/me');

        self::assertResponseStatusCodeSame(401);
        self::assertSame('unauthorized', $this->errorCode());
    }

    public function testEditorByCookieHasNoAdministratorSections(): void
    {
        $this->signIn(self::EDITOR);

        $this->request('GET', '/api/v1/admin/admins');

        self::assertResponseStatusCodeSame(403);
        self::assertSame('forbidden', $this->errorCode());

        $this->request('GET', '/api/v1/admin/auth/me');
        self::assertResponseIsSuccessful('403 does not end the session.');
    }

    public function testChangesByCookieRequireCsrfProof(): void
    {
        $this->signIn(self::EDITOR);
        $game = ['slug' => 'lineage-2', 'name' => ['ru' => 'Lineage 2']];

        foreach ([[], [...self::CSRF, 'Sec-Fetch-Site' => 'cross-site'], ['Authorization' => 'Basic eDp4']] as $headers) {
            $this->request('POST', '/api/v1/admin/games', $game, headers: $headers);
            self::assertResponseStatusCodeSame(403);
            self::assertSame('csrf_check_failed', $this->errorCode());
        }

        self::assertSame(0, $this->connection()->fetchOne('SELECT COUNT(*) FROM games'));
        self::assertSame(0, $this->connection()->fetchOne('SELECT COUNT(*) FROM admin_action_log'));

        $this->request('POST', '/api/v1/admin/games', $game, headers: self::CSRF);
        self::assertResponseStatusCodeSame(201);
    }

    public function testUploadByCookie(): void
    {
        $this->signIn(self::EDITOR);
        $path = tempnam(sys_get_temp_dir(), 'upload');
        self::assertIsString($path);
        file_put_contents($path, (string) base64_decode(self::PNG, true));
        $upload = static fn (): array => ['file' => new UploadedFile($path, 'logo.png', null, null, true)];

        $this->client->request('POST', '/api/v1/admin/media', files: $upload(), server: ['HTTP_ACCEPT' => 'application/json']);
        self::assertResponseStatusCodeSame(403);
        self::assertSame('csrf_check_failed', $this->errorCode());

        file_put_contents($path, (string) base64_decode(self::PNG, true));
        $this->client->request('POST', '/api/v1/admin/media', files: $upload(), server: ['HTTP_ACCEPT' => 'application/json', 'HTTP_X_CSRF_PROTECTION' => '1']);
        self::assertResponseStatusCodeSame(201);
        self::assertSame('image/png', $this->data()['mime_type']);
    }

    public function testSignOutRevokesTokenAndIsLoggedForItsAdmin(): void
    {
        $other = $this->adminToken;
        $this->signIn(self::EDITOR);
        $value = $this->cookieValue();

        $this->request('DELETE', '/api/v1/admin/auth/session');
        self::assertResponseStatusCodeSame(403);
        self::assertSame('csrf_check_failed', $this->errorCode());

        $this->request('DELETE', '/api/v1/admin/auth/session', headers: self::CSRF);
        self::assertResponseStatusCodeSame(204);
        $cleared = $this->issuedCookie();
        self::assertTrue($cleared->isCleared());
        self::assertSame(['/api/v1/admin', true, Cookie::SAMESITE_STRICT, false], [$cleared->getPath(), $cleared->isHttpOnly(), $cleared->getSameSite(), $cleared->isSecure()]);

        $this->request('GET', '/api/v1/admin/auth/me', token: $value);
        self::assertResponseStatusCodeSame(401);
        $this->request('GET', '/api/v1/admin/auth/me', token: $other);
        self::assertResponseIsSuccessful('Other sessions stay.');

        $this->request('DELETE', '/api/v1/admin/auth/session', headers: self::CSRF);
        self::assertResponseStatusCodeSame(204);

        $log = $this->connection()->fetchAllAssociative('SELECT a.email, l.method, l.path FROM admin_action_log l JOIN admin_users a ON a.id = l.admin_id');
        self::assertSame([['email' => self::EDITOR, 'method' => 'DELETE', 'path' => '/api/v1/admin/auth/session']], $log);
    }

    public function testSignInOverAnotherAdminCookieIsNotLogged(): void
    {
        $this->administratorToken();
        $this->signIn('root@example.com');
        self::assertResponseStatusCodeSame(204);

        $this->signIn(self::EDITOR);
        self::assertResponseStatusCodeSame(204);

        self::assertSame(0, $this->connection()->fetchOne('SELECT COUNT(*) FROM admin_action_log'));
        $this->request('GET', '/api/v1/admin/auth/me');
        self::assertSame(self::EDITOR, $this->data()['email']);
    }

    public function testSignInSharesAttemptCounterWithLogin(): void
    {
        for ($attempt = 1; $attempt <= 3; ++$attempt) {
            $this->request('POST', '/api/v1/admin/auth/login', ['email' => self::EDITOR, 'password' => 'wrong-password']);
            self::assertResponseStatusCodeSame(401);
        }

        // The parent already signed in once through /login.
        $this->signIn(self::EDITOR, 'wrong-password');
        self::assertResponseStatusCodeSame(401);

        $this->signIn(self::EDITOR, 'wrong-password');
        self::assertResponseStatusCodeSame(429);

        $this->request('POST', '/api/v1/admin/auth/login', ['email' => self::EDITOR, 'password' => 'wrong-password']);
        self::assertResponseStatusCodeSame(429);
    }

    /**
     * @param array<string, string> $headers
     */
    private function signIn(string $email, string $password = self::PASSWORD, array $headers = self::CSRF): void
    {
        $this->request('POST', '/api/v1/admin/auth/session', ['email' => $email, 'password' => $password], headers: $headers);
    }

    /**
     * Sign-in also sets the trusted device cookie (T-079), sign-out does not touch it.
     */
    private function issuedCookie(): Cookie
    {
        $cookies = array_values(array_filter(
            $this->client->getResponse()->headers->getCookies(),
            static fn (Cookie $cookie): bool => 'admin_trusted_device' !== $cookie->getName(),
        ));
        self::assertCount(1, $cookies);
        self::assertSame('admin_session', $cookies[0]->getName());

        return $cookies[0];
    }

    private function cookieValue(): string
    {
        $cookie = $this->client->getCookieJar()->get('admin_session', '/api/v1/admin', 'localhost');
        self::assertNotNull($cookie);

        return $cookie->getValue();
    }

    private function setCookie(string $value, string $name = 'admin_session', string $path = '/api/v1/admin'): void
    {
        $this->client->getCookieJar()->clear();
        $this->client->getCookieJar()->set(new BrowserCookie($name, $value, null, $path, 'localhost'));
    }
}
