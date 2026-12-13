<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Admin\Application\CreateAdmin;
use App\Admin\Domain\Model\AdminRole;
use App\Tests\Functional\ApiTestCase;
use Symfony\Component\BrowserKit\Cookie as BrowserCookie;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * T-079: trusted device cookie of the administration panel (analyst document, section 11, scenarios D-S1 to D-S19).
 * Every attempt comes from its own address behind the trusted proxy unless a test checks the per-IP limit,
 * and every request carries only the cookies the test gives it.
 */
final class AdminTrustedDeviceTest extends ApiTestCase
{
    use ClockSensitiveTrait;

    private const string PROXY = '10.0.0.10';
    private const string EMAIL = 'editor@example.com';
    private const string OTHER = 'writer@example.com';
    private const string ROOT = 'root@example.com';
    private const string PASSWORD = 'admin-password';
    private const string WRONG = 'wrong-password';
    private const string NAME = 'admin_trusted_device';

    private MockClock $clock;

    private int $address = 0;

    private int $editorId;

    /**
     * D-S1, K4.1.
     */
    public function testSuccessfulSignInSetsTheCookieThroughBothEndpoints(): void
    {
        $this->start();
        $this->signIn(self::EMAIL, self::PASSWORD, 'session');
        self::assertResponseStatusCodeSame(204);

        $names = array_map(static fn (Cookie $cookie): string => $cookie->getName(), $this->client->getResponse()->headers->getCookies());
        sort($names);
        self::assertSame(['admin_session', self::NAME], $names);

        $cookie = $this->issuedDevice();
        self::assertTrue($cookie->isHttpOnly());
        self::assertSame(Cookie::SAMESITE_STRICT, $cookie->getSameSite());
        self::assertSame('/api/v1/admin/auth', $cookie->getPath());
        self::assertNull($cookie->getDomain());
        self::assertFalse($cookie->isSecure());
        // Max-Age is counted by the real clock, the expiry by the frozen one.
        self::assertSame($this->clock->now()->getTimestamp() + 30 * 24 * 3600, $cookie->getExpiresTime());
        self::assertLessThanOrEqual(256, \strlen((string) $cookie->getValue()));

        $this->signIn(self::EMAIL, self::PASSWORD, 'login');
        self::assertResponseStatusCodeSame(200);
        self::assertResponseHeaderSame('Cache-Control', 'no-store, private');
        self::assertSame('/api/v1/admin/auth', $this->issuedDevice()->getPath());
    }

    /**
     * K4.1: an unsuccessful answer neither sets nor changes the cookie.
     */
    public function testUnsuccessfulAnswersSetNoCookie(): void
    {
        $this->start();
        $device = $this->trustedDevice();

        $this->signIn(self::EMAIL, self::WRONG, device: $device);
        self::assertResponseStatusCodeSame(401);
        $this->assertNoCookieSet();

        $this->signIn(self::EMAIL, '', device: $device);
        self::assertResponseStatusCodeSame(422);
        $this->assertNoCookieSet();

        $this->client->request('POST', '/api/v1/admin/auth/session', server: $this->server($this->nextAddress(), csrf: false), content: $this->body(self::EMAIL, self::PASSWORD));
        self::assertResponseStatusCodeSame(403);
        $this->assertNoCookieSet();

        $this->failSignIns(10);
        $this->signIn(self::EMAIL, self::PASSWORD);
        self::assertResponseStatusCodeSame(429);
        $this->assertNoCookieSet();
    }

    /**
     * Finding B3 of the security review: another site must not sign a browser in with an HTML form and replace its cookie.
     * Both sign-in endpoints accept only a JSON body.
     */
    public function testFormBodyIsRejectedSoAnotherSiteCannotReplaceTheCookie(): void
    {
        $this->start();
        $form = http_build_query(['email' => self::EMAIL, 'password' => self::PASSWORD]);

        foreach (['login', 'session'] as $endpoint) {
            foreach (['application/x-www-form-urlencoded', 'multipart/form-data; boundary=x', 'text/plain'] as $contentType) {
                $this->useCookies(null);
                $this->client->request(
                    'POST',
                    '/api/v1/admin/auth/'.$endpoint,
                    server: ['CONTENT_TYPE' => $contentType] + $this->server($this->nextAddress()),
                    content: $form,
                );

                $case = $endpoint.', '.$contentType;
                self::assertResponseStatusCodeSame(415, $case);
                self::assertSame('unsupported_media_type', $this->errorCode(), $case);
                $this->assertNoCookieSet();
                self::assertStringNotContainsString('access_token', (string) $this->client->getResponse()->getContent(), $case);
            }
        }

        self::assertSame(0, $this->connection()->fetchOne('SELECT COUNT(*) FROM admin_sign_in_failures'), 'Rejected bodies are not sign-in failures.');
        self::assertSame(0, $this->connection()->fetchOne('SELECT COUNT(*) FROM admin_access_tokens'));

        $this->client->request(
            'POST',
            '/api/v1/admin/auth/session',
            server: ['CONTENT_TYPE' => 'application/json; charset=utf-8'] + $this->server($this->nextAddress()),
            content: $this->body(self::EMAIL, self::PASSWORD),
        );
        self::assertResponseStatusCodeSame(204, 'JSON with a charset, as browsers may send it, still signs in.');
    }

    /**
     * D-S2 and D-S14 (closes finding B1): sign-out keeps the cookie, the browser signs in while others are delayed.
     */
    public function testTrustedBrowserSignsInAfterSignOutWhileTheAccountIsDelayed(): void
    {
        $this->start();
        $device = $this->trustedDevice();

        $this->useCookies($device);
        $this->client->request('DELETE', '/api/v1/admin/auth/session', server: $this->server($this->nextAddress()));
        self::assertResponseStatusCodeSame(204);
        self::assertSame([], array_filter(
            $this->client->getResponse()->headers->getCookies(),
            static fn (Cookie $cookie): bool => self::NAME === $cookie->getName(),
        ), 'Sign-out does not clear the trusted device cookie.');

        $this->failSignIns(10);
        $this->signIn(self::EMAIL, self::PASSWORD);
        $this->assertDelayed(30);

        $this->signIn(self::EMAIL, self::PASSWORD, device: $device);
        self::assertResponseStatusCodeSame(204);
    }

    /**
     * D-S3: each sign-in issues the cookie again with a fresh term and the same device.
     */
    public function testSignInAgainRenewsTheTerm(): void
    {
        $this->start();
        $device = $this->trustedDevice();
        $this->clock->sleep(10 * 24 * 3600);

        $this->signIn(self::EMAIL, self::PASSWORD, device: $device);
        self::assertResponseStatusCodeSame(204);
        $renewed = $this->issuedDevice();

        self::assertSame($this->clock->now()->getTimestamp() + 30 * 24 * 3600, $renewed->getExpiresTime());
        self::assertSame(explode('.', $device)[2], explode('.', (string) $renewed->getValue())[2], 'The device keeps its id.');
    }

    /**
     * D-S4 and D-S5, K4.4: failures with the cookie are counted per device and do not delay the account.
     */
    public function testFailuresWithTheCookieAreCountedPerDevice(): void
    {
        $this->start();
        $device = $this->trustedDevice();
        $this->failSignIns(10);

        $this->signIn(self::EMAIL, self::WRONG, device: $device);
        self::assertResponseStatusCodeSame(401, 'The account delay does not apply to the trusted device.');
        $this->signIn(self::EMAIL, self::PASSWORD, device: $device);
        self::assertResponseStatusCodeSame(204);
        $this->signIn(self::EMAIL, self::PASSWORD);
        $this->assertDelayed(30);

        $this->clock->sleep(15 * 60);
        $device = $this->trustedDevice();

        for ($i = 1; $i <= 10; ++$i) {
            $this->signIn(self::EMAIL, self::WRONG, device: $device);
            self::assertResponseStatusCodeSame(401);
        }

        $this->signIn(self::EMAIL, self::PASSWORD, device: $device);
        $this->assertDelayed(30);

        $this->signIn(self::EMAIL, self::PASSWORD);
        self::assertResponseStatusCodeSame(204, 'Failures of the device did not grow the account counter.');

        // D-S18.
        self::assertSame(
            [['invalid_credentials', false, 10], ['invalid_credentials', true, 11], ['account_limited', false, 1], ['device_limited', true, 1]],
            $this->failureCounts(),
        );
    }

    /**
     * D-S6, K4.5: the per-IP limit applies with the cookie as well.
     */
    public function testPerIpLimitAppliesWithTheCookie(): void
    {
        $this->start();
        $device = $this->trustedDevice();

        for ($i = 1; $i <= 5; ++$i) {
            $this->signIn(self::EMAIL, self::PASSWORD, device: $device, clientIp: '203.0.113.7');
            self::assertResponseStatusCodeSame(204);
        }

        $this->signIn(self::EMAIL, self::PASSWORD, device: $device, clientIp: '203.0.113.7');
        self::assertResponseStatusCodeSame(429);
    }

    /**
     * D-S7 to D-S11, K4.3: an invalid cookie is the same as none.
     */
    public function testInvalidCookieIsTheSameAsNone(): void
    {
        $this->start();
        $device = $this->trustedDevice();
        $other = $this->trustedDevice(self::OTHER);
        $parts = explode('.', $device);
        $alteredSignature = $parts;
        $alteredSignature[5] = ('A' === $parts[5][0] ? 'B' : 'A').substr($parts[5], 1);
        $alteredAccount = $parts;
        $alteredAccount[1] = (string) ((int) $parts[1] + 1);
        $alteredTerm = $parts;
        $alteredTerm[3] = (string) ((int) $parts[3] + 3600);

        $this->failSignIns(10);
        $this->signIn(self::EMAIL, self::PASSWORD);
        $this->assertDelayed(30);
        $expected = $this->client->getResponse()->getContent();

        $invalid = [
            'another account' => $other,
            'altered signature' => implode('.', $alteredSignature),
            'altered account' => implode('.', $alteredAccount),
            'altered term' => implode('.', $alteredTerm),
            'garbage' => 'not-a-token',
            'empty' => '',
            'too long' => str_repeat('a', 5000),
        ];

        foreach ($invalid as $case => $value) {
            $this->signIn(self::EMAIL, self::PASSWORD, device: $value);
            $this->assertDelayed(30, $case);
            self::assertSame($expected, $this->client->getResponse()->getContent(), $case);
        }

        $this->signIn(self::EMAIL, self::PASSWORD, device: $device);
        self::assertResponseStatusCodeSame(204, 'The original cookie still works.');
    }

    /**
     * D-S9: the cookie expires 30 days after it was set.
     */
    public function testExpiredCookieIsTheSameAsNone(): void
    {
        $this->start();
        $device = $this->trustedDevice();
        $this->clock->sleep(31 * 24 * 3600);
        $this->failSignIns(10);

        $this->signIn(self::EMAIL, self::PASSWORD, device: $device);

        $this->assertDelayed(30);
    }

    /**
     * D-S12 and D-S15, K4.6: a new password revokes all trusted devices, a role change does not.
     */
    public function testNewPasswordRevokesTrustedDevicesAndRoleChangeDoesNot(): void
    {
        $this->start();
        $device = $this->trustedDevice();
        $second = $this->trustedDevice();
        $root = $this->administratorToken();

        $this->client->getCookieJar()->clear();
        $this->request('PUT', '/api/v1/admin/admins/'.$this->editorId, ['role' => 'editor'], $root);
        self::assertResponseIsSuccessful();
        $this->failSignIns(10);
        $this->signIn(self::EMAIL, self::PASSWORD, device: $device);
        self::assertResponseStatusCodeSame(204, 'A role change keeps trusted devices.');

        $this->clock->sleep(15 * 60);
        $this->client->getCookieJar()->clear();
        $this->request('PUT', '/api/v1/admin/admins/'.$this->editorId, ['role' => 'editor', 'password' => 'new-admin-password'], $root);
        self::assertResponseIsSuccessful();
        $this->failSignIns(10);

        foreach ([$device, $second] as $revoked) {
            $this->signIn(self::EMAIL, 'new-admin-password', device: $revoked);
            $this->assertDelayed(30);
        }

        $this->clock->sleep(30);
        $this->signIn(self::EMAIL, 'new-admin-password', device: $device);
        self::assertResponseStatusCodeSame(204);
        $renewed = (string) $this->issuedDevice()->getValue();

        $this->signIn(self::EMAIL, self::WRONG);
        self::assertResponseStatusCodeSame(401);
        $this->signIn(self::EMAIL, 'new-admin-password', device: $renewed);
        self::assertResponseStatusCodeSame(204, 'The cookie issued after the new password works.');
    }

    /**
     * D-S13: a deleted account makes its cookies invalid, also for a new account with the same email.
     */
    public function testCookieOfDeletedAccountDoesNotFitANewAccountWithTheSameEmail(): void
    {
        $this->start();
        $device = $this->trustedDevice();
        $root = $this->administratorToken();

        $this->client->getCookieJar()->clear();
        $this->request('DELETE', '/api/v1/admin/admins/'.$this->editorId, token: $root);
        self::assertResponseStatusCodeSame(204);
        static::getContainer()->get(CreateAdmin::class)->create(self::EMAIL, self::PASSWORD, AdminRole::Editor);

        $this->failSignIns(10);
        $this->signIn(self::EMAIL, self::PASSWORD, device: $device);

        $this->assertDelayed(30);
    }

    /**
     * D-S16, K4.8 (closes finding B2): a sign-in in between does not change what an outsider sees.
     */
    public function testOutsiderCannotTellWhetherSomeoneSignedIn(): void
    {
        $this->start();
        static::getContainer()->get(CreateAdmin::class)->create(self::OTHER, self::PASSWORD, AdminRole::Editor);
        $answers = [];

        foreach (['signed in' => self::EMAIL, 'not signed in' => self::OTHER, 'unknown' => 'nobody@example.com'] as $case => $email) {
            $this->failSignIns(9, $email);

            if ('signed in' === $case) {
                $this->signIn($email, self::PASSWORD);
                self::assertResponseStatusCodeSame(204);
            }

            $this->signIn($email, self::WRONG);
            $tenth = $this->client->getResponse();
            $this->signIn($email, self::WRONG);
            $next = $this->client->getResponse();

            $answers[$case] = [
                $tenth->getStatusCode(), $tenth->getContent(),
                $next->getStatusCode(), $next->getContent(), $next->headers->get('Retry-After'),
            ];
        }

        self::assertSame(429, $answers['signed in'][2]);
        self::assertSame($answers['signed in'], $answers['not signed in']);
        self::assertSame($answers['signed in'], $answers['unknown']);
    }

    /**
     * D-S17: the cookie never applies to an unknown email.
     */
    public function testCookieDoesNotApplyToAnUnknownEmail(): void
    {
        $this->start();
        $device = $this->trustedDevice();
        $this->failSignIns(10, 'nobody@example.com');

        $this->signIn('nobody@example.com', self::PASSWORD, device: $device);

        $this->assertDelayed(30);
    }

    /**
     * D-S19, K4.7: no personal data in the cookie, the cookie is not logged.
     */
    public function testCookieCarriesNoPersonalDataAndIsNotLogged(): void
    {
        $this->start();
        $device = $this->trustedDevice();

        self::assertMatchesRegularExpression('/^v1\.'.$this->editorId.'\.[A-Za-z0-9_-]{22}\.\d+\.0\.[A-Za-z0-9_-]{43}$/', $device);
        self::assertStringNotContainsStringIgnoringCase('editor', $device);
        self::assertStringNotContainsString('198.51.100', $device);

        for ($i = 1; $i <= 11; ++$i) {
            $this->signIn(self::EMAIL, self::WRONG, device: $device);
        }

        $dump = json_encode($this->connection()->fetchAllAssociative('SELECT * FROM admin_sign_in_failures'), \JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString($device, $dump);
        self::assertStringNotContainsString(explode('.', $device)[2], $dump, 'Not even the device id is logged.');
    }

    /**
     * Also freezes the time. Not in setUp(): the clock trait resets the clock in its own #[Before] hook.
     */
    private function start(): void
    {
        $clock = self::mockTime('2026-12-13 10:00:00');
        self::assertInstanceOf(MockClock::class, $clock);
        $this->clock = $clock;
        $this->editorId = static::getContainer()->get(CreateAdmin::class)->create(self::EMAIL, self::PASSWORD, AdminRole::Editor)->id();
    }

    /**
     * Signs in a fresh browser and returns its trusted device cookie.
     */
    private function trustedDevice(string $email = self::EMAIL): string
    {
        if (self::OTHER === $email && 0 === $this->connection()->fetchOne('SELECT COUNT(*) FROM admin_users WHERE email = ?', [$email])) {
            static::getContainer()->get(CreateAdmin::class)->create($email, self::PASSWORD, AdminRole::Editor);
        }

        $this->signIn($email, self::PASSWORD);
        self::assertResponseStatusCodeSame(204);

        return (string) $this->issuedDevice()->getValue();
    }

    private function administratorToken(): string
    {
        static::getContainer()->get(CreateAdmin::class)->create(self::ROOT, self::PASSWORD, AdminRole::Administrator);
        $this->signIn(self::ROOT, self::PASSWORD, 'login');
        self::assertResponseStatusCodeSame(200);
        $data = $this->json()['data'] ?? null;
        self::assertIsArray($data);
        $token = $data['access_token'] ?? null;
        self::assertIsString($token);

        return $token;
    }

    private function failSignIns(int $times, string $email = self::EMAIL): void
    {
        for ($i = 1; $i <= $times; ++$i) {
            $this->signIn($email, self::WRONG);
            self::assertResponseStatusCodeSame(401);
        }
    }

    private function signIn(string $email, string $password, string $endpoint = 'session', ?string $device = null, ?string $clientIp = null): void
    {
        $this->useCookies($device);
        $this->client->request(
            'POST',
            '/api/v1/admin/auth/'.$endpoint,
            server: $this->server($clientIp ?? $this->nextAddress()),
            content: $this->body($email, $password),
        );
    }

    private function useCookies(?string $device): void
    {
        $this->client->getCookieJar()->clear();

        if (null !== $device) {
            $this->client->getCookieJar()->set(new BrowserCookie(self::NAME, $device, null, '/api/v1/admin/auth', 'localhost'));
        }
    }

    private function issuedDevice(): Cookie
    {
        $cookies = array_values(array_filter(
            $this->client->getResponse()->headers->getCookies(),
            static fn (Cookie $cookie): bool => self::NAME === $cookie->getName(),
        ));
        self::assertCount(1, $cookies);

        return $cookies[0];
    }

    private function assertNoCookieSet(): void
    {
        self::assertSame([], $this->client->getResponse()->headers->getCookies());
    }

    private function assertDelayed(int $retryAfter, string $message = ''): void
    {
        self::assertResponseStatusCodeSame(429, $message);
        self::assertSame(['error' => ['code' => 'too_many_requests', 'message' => 'Too Many Requests']], $this->json(), $message);
        self::assertResponseHeaderSame('Retry-After', (string) $retryAfter, $message);
        $this->assertNoCookieSet();
    }

    /**
     * @return list<array{string, bool, int}>
     */
    private function failureCounts(): array
    {
        $rows = $this->connection()->fetchAllAssociative(
            'SELECT reason, trusted_device, COUNT(*) AS n FROM admin_sign_in_failures GROUP BY reason, trusted_device ORDER BY MIN(id)',
        );

        return array_map(static function (array $row): array {
            self::assertIsString($row['reason']);
            self::assertIsBool($row['trusted_device']);
            self::assertIsInt($row['n']);

            return [$row['reason'], $row['trusted_device'], $row['n']];
        }, $rows);
    }

    /**
     * @return array<string, string>
     */
    private function server(string $clientIp, bool $csrf = true): array
    {
        $server = [
            'REMOTE_ADDR' => self::PROXY,
            'HTTP_X_FORWARDED_FOR' => $clientIp,
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
        ];

        if ($csrf) {
            $server['HTTP_X_CSRF_PROTECTION'] = '1';
        }

        return $server;
    }

    private function body(string $email, string $password): string
    {
        return json_encode(['email' => $email, 'password' => $password], \JSON_THROW_ON_ERROR);
    }

    private function nextAddress(): string
    {
        ++$this->address;

        return '198.51.100.'.$this->address;
    }
}
