<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Admin\Application\CreateAdmin;
use App\Admin\Domain\Model\AdminRole;
use App\Tests\Functional\ApiTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * T-079: delay after failed sign-ins per account (analyst document, sections 3 and 4).
 * Every attempt comes from its own address behind the trusted proxy, so the per-IP limit never interferes.
 */
final class AdminSignInThrottleTest extends ApiTestCase
{
    use ClockSensitiveTrait;

    private const string PROXY = '10.0.0.10';
    private const string EMAIL = 'editor@example.com';
    private const string PASSWORD = 'admin-password';
    private const string WRONG = 'wrong-password';

    private MockClock $clock;

    private int $address = 0;

    public function testCorrectPasswordIsDelayedAfterTenthFailureFromAnyAddressAndEndpoint(): void
    {
        $adminId = $this->createAdmin();

        for ($i = 1; $i <= 10; ++$i) {
            $this->signIn(self::EMAIL, self::WRONG, 0 === $i % 2 ? 'session' : 'login');
            self::assertResponseStatusCodeSame(401, 'Failure '.$i.' is answered normally.');
        }

        $this->signIn(self::EMAIL, self::PASSWORD);
        $this->assertDelayed(30);

        $this->signIn(self::EMAIL, self::PASSWORD, 'session');
        $this->assertDelayed(30);
        self::assertResponseNotHasCookie('admin_session');

        $this->clock->sleep(29);
        $this->signIn(self::EMAIL, self::PASSWORD);
        $this->assertDelayed(1);

        $this->clock->sleep(1);
        $this->signIn(self::EMAIL, self::PASSWORD);
        self::assertResponseIsSuccessful('Rejected attempts do not extend the delay.');

        // T-106: the three rejections within one minute are logged once.
        self::assertSame(
            ['invalid_credentials' => 10, 'account_limited' => 1],
            $this->failureCountsByReason(),
        );
        self::assertSame([$adminId], $this->distinctLoggedAdminIds());
    }

    public function testDelayDoublesWithEachFurtherFailure(): void
    {
        $this->createAdmin();
        $this->failSignIns(10);

        foreach ([60, 120, 240] as $expectedDelay) {
            $this->clock->sleep($expectedDelay / 2);
            $this->signIn(self::EMAIL, self::WRONG);
            self::assertResponseStatusCodeSame(401);

            $this->signIn(self::EMAIL, self::PASSWORD);
            $this->assertDelayed($expectedDelay);
        }
    }

    /**
     * Scenario C3 of analyst version 2 and the decision of the business on question 10.3:
     * a success does not reset the account counter (only a trusted device counter is reset, see AdminTrustedDeviceTest).
     */
    public function testSuccessfulSignInDoesNotResetTheAccountCounter(): void
    {
        $this->createAdmin();
        $this->failSignIns(10);
        $this->clock->sleep(30);

        $this->signIn(self::EMAIL, self::PASSWORD);
        self::assertResponseIsSuccessful();

        // Another browser, not trusted yet.
        $this->client->getCookieJar()->clear();
        $this->signIn(self::EMAIL, self::WRONG);
        self::assertResponseStatusCodeSame(401, 'The eleventh failure.');
        $this->signIn(self::EMAIL, self::PASSWORD);
        $this->assertDelayed(60);
    }

    public function testDelayEndsWhenFailuresLeaveTheFifteenMinuteWindow(): void
    {
        $this->createAdmin();
        $this->failSignIns(10);

        $this->clock->sleep(15 * 60);

        $this->signIn(self::EMAIL, self::PASSWORD);
        self::assertResponseIsSuccessful();
    }

    public function testUnknownEmailIsCountedAndAnsweredLikeExistingOne(): void
    {
        $this->createAdmin();

        $this->failSignIns(10);
        $this->signIn(self::EMAIL, self::PASSWORD);
        self::assertResponseStatusCodeSame(429);
        $existing = [$this->client->getResponse()->getContent(), $this->client->getResponse()->headers->get('Retry-After')];

        for ($i = 1; $i <= 10; ++$i) {
            $this->signIn('nobody@example.com', self::WRONG);
            self::assertResponseStatusCodeSame(401);
        }

        $this->signIn('nobody@example.com', self::PASSWORD);
        self::assertResponseStatusCodeSame(429);
        $unknown = [$this->client->getResponse()->getContent(), $this->client->getResponse()->headers->get('Retry-After')];

        self::assertSame($existing, $unknown);
        self::assertSame(11, $this->failuresWithoutAdmin('nobody@example.com'));
    }

    public function testCounterKeyIsTheNormalizedEmail(): void
    {
        $this->createAdmin();
        $this->failSignIns(10);

        $this->signIn(' Editor@EXAMPLE.com ', self::PASSWORD);

        $this->assertDelayed(30);
    }

    public function testOtherAccountFromTheSameAddressIsNotDelayed(): void
    {
        $this->createAdmin();
        static::getContainer()->get(CreateAdmin::class)->create('root@example.com', self::PASSWORD, AdminRole::Administrator);
        $this->failSignIns(10);

        $this->client->request('POST', '/api/v1/admin/auth/login', server: $this->server('198.51.100.200'), content: $this->body('root@example.com', self::PASSWORD));
        self::assertResponseIsSuccessful();
    }

    public function testValidationErrorsAndCsrfRejectionsAreNotCounted(): void
    {
        $this->createAdmin();
        $this->failSignIns(9);

        $this->signIn(self::EMAIL, '');
        self::assertResponseStatusCodeSame(422);
        $this->client->request('POST', '/api/v1/admin/auth/session', server: $this->server($this->nextAddress(), csrf: false), content: $this->body(self::EMAIL, self::WRONG));
        self::assertResponseStatusCodeSame(403);

        $this->signIn(self::EMAIL, self::PASSWORD);
        self::assertResponseIsSuccessful();
        self::assertSame(['invalid_credentials' => 9], $this->failureCountsByReason());
    }

    /**
     * T-106: at most one "account_limited" record per login per minute; other logins are logged separately.
     */
    public function testRejectionsByTheDelayAreLoggedAtMostOnceAMinutePerLogin(): void
    {
        $this->createAdmin();
        $this->failSignIns(10);

        for ($i = 1; $i <= 3; ++$i) {
            $this->signIn(self::EMAIL, self::PASSWORD, 0 === $i % 2 ? 'session' : 'login');
            $this->assertDelayed(30);
        }

        $this->signIn(' Editor@EXAMPLE.com ', self::PASSWORD);
        $this->assertDelayed(30);
        self::assertSame(1, $this->accountLimitedRecords(self::EMAIL), 'The same normalized login within the minute.');

        // The eleventh failure keeps the account delayed until 90 s.
        $this->clock->sleep(30);
        $this->signIn(self::EMAIL, self::WRONG);
        self::assertResponseStatusCodeSame(401);

        $this->clock->sleep(29);
        $this->signIn(self::EMAIL, self::PASSWORD);
        $this->assertDelayed(31);
        self::assertSame(1, $this->accountLimitedRecords(self::EMAIL), '59 s after the record.');

        $this->clock->sleep(1);
        $this->signIn(self::EMAIL, self::PASSWORD);
        $this->assertDelayed(30);
        $this->signIn(self::EMAIL, self::PASSWORD);
        $this->assertDelayed(30);
        self::assertSame(2, $this->accountLimitedRecords(self::EMAIL), 'A minute after the record.');

        for ($i = 1; $i <= 10; ++$i) {
            $this->signIn('nobody@example.com', self::WRONG);
            self::assertResponseStatusCodeSame(401);
        }

        $this->signIn('nobody@example.com', self::PASSWORD);
        self::assertResponseStatusCodeSame(429);
        self::assertSame(1, $this->accountLimitedRecords('nobody@example.com'), 'Another login has its own minute.');
    }

    public function testLogKeepsNoPasswordAndNoInputThatIsNotAnEmail(): void
    {
        $this->createAdmin();

        $this->signIn('my-secret-passphrase', self::WRONG);
        self::assertResponseStatusCodeSame(401);
        $this->signIn(self::EMAIL, 'typed-secret-123', 'session');
        self::assertResponseStatusCodeSame(401);
        $this->signIn(self::EMAIL, self::PASSWORD);
        self::assertResponseIsSuccessful();

        $rows = $this->connection()->fetchAllAssociative('SELECT reason, admin_id, email, client_ip, endpoint FROM admin_sign_in_failures ORDER BY id');

        self::assertCount(2, $rows, 'A successful sign-in is not logged.');
        self::assertSame(['invalid_credentials', null, null, 'login'], [$rows[0]['reason'], $rows[0]['admin_id'], $rows[0]['email'], $rows[0]['endpoint']]);
        self::assertSame(['invalid_credentials', self::EMAIL, 'session'], [$rows[1]['reason'], $rows[1]['email'], $rows[1]['endpoint']]);
        self::assertNotNull($rows[1]['admin_id']);
        self::assertSame('198.51.100.2', $rows[1]['client_ip']);

        $dump = json_encode($rows, \JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString('my-secret-passphrase', $dump);
        self::assertStringNotContainsString('typed-secret-123', $dump);
        self::assertStringNotContainsString(self::PASSWORD, $dump);
    }

    /**
     * Also freezes the time. Not in setUp(): the trait resets the clock in its own #[Before] hook.
     */
    private function createAdmin(): int
    {
        $clock = self::mockTime('2026-12-12 10:00:00');
        self::assertInstanceOf(MockClock::class, $clock);
        $this->clock = $clock;

        return static::getContainer()->get(CreateAdmin::class)->create(self::EMAIL, self::PASSWORD, AdminRole::Editor)->id();
    }

    private function failSignIns(int $times): void
    {
        for ($i = 1; $i <= $times; ++$i) {
            $this->signIn(self::EMAIL, self::WRONG);
            self::assertResponseStatusCodeSame(401);
        }
    }

    private function signIn(string $email, string $password, string $endpoint = 'login'): void
    {
        $this->client->request(
            'POST',
            '/api/v1/admin/auth/'.$endpoint,
            server: $this->server($this->nextAddress()),
            content: $this->body($email, $password),
        );
    }

    private function assertDelayed(int $retryAfter): void
    {
        self::assertResponseStatusCodeSame(429);
        self::assertSame('too_many_requests', $this->errorCode());
        self::assertSame(['error' => ['code' => 'too_many_requests', 'message' => 'Too Many Requests']], $this->json());
        self::assertResponseHeaderSame('Retry-After', (string) $retryAfter);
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

    /**
     * @return array<string, int>
     */
    private function failureCountsByReason(): array
    {
        $counts = [];

        foreach ($this->connection()->fetchAllAssociative('SELECT reason, COUNT(*) AS n FROM admin_sign_in_failures GROUP BY reason ORDER BY reason DESC') as $row) {
            self::assertIsString($row['reason']);
            self::assertIsInt($row['n']);
            $counts[$row['reason']] = $row['n'];
        }

        return $counts;
    }

    /**
     * @return list<mixed>
     */
    private function distinctLoggedAdminIds(): array
    {
        return $this->connection()->fetchFirstColumn('SELECT DISTINCT admin_id FROM admin_sign_in_failures');
    }

    private function accountLimitedRecords(string $email): int
    {
        $count = $this->connection()->fetchOne("SELECT COUNT(*) FROM admin_sign_in_failures WHERE reason = 'account_limited' AND email = ?", [$email]);
        self::assertIsInt($count);

        return $count;
    }

    private function failuresWithoutAdmin(string $email): int
    {
        $count = $this->connection()->fetchOne('SELECT COUNT(*) FROM admin_sign_in_failures WHERE admin_id IS NULL AND email = ?', [$email]);
        self::assertIsInt($count);

        return $count;
    }
}
