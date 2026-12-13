<?php

declare(strict_types=1);

namespace App\Tests\Functional\User;

use App\Admin\Application\CreateAdmin;
use App\Admin\Domain\Model\AdminRole;
use App\Shared\Application\Security\PasswordHasher;
use App\Tests\Functional\ApiTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * T-092: delay after failed sign-ins per site user account (analyst document, section 3; criteria K1 and K3).
 * Every attempt comes from its own address behind the trusted proxy, so the per-IP limit never interferes unless a test wants it.
 */
final class UserSignInThrottleTest extends ApiTestCase
{
    use ClockSensitiveTrait;

    private const string PROXY = '10.0.0.10';
    private const string EMAIL = 'player@example.com';
    private const string PASSWORD = 'player-password';
    private const string WRONG = 'wrong-password';

    private MockClock $clock;

    private int $address = 0;

    public function testCorrectPasswordIsDelayedAfterTenthFailureFromAnyAddressAndEndpoint(): void
    {
        $this->registerUser();

        for ($i = 1; $i <= 10; ++$i) {
            $this->signIn(self::EMAIL, self::WRONG, 0 === $i % 2 ? 'session' : 'login');
            self::assertResponseStatusCodeSame(401, 'Failure '.$i.' is answered normally.');
            self::assertSame('invalid_credentials', $this->errorCode());
        }

        $this->signIn(self::EMAIL, self::PASSWORD);
        $this->assertDelayed(30);

        $this->signIn(self::EMAIL, self::PASSWORD, 'session');
        $this->assertDelayed(30);
        self::assertResponseNotHasCookie('site_session');

        $this->clock->sleep(29);
        $this->signIn(self::EMAIL, self::PASSWORD);
        $this->assertDelayed(1);

        $this->clock->sleep(1);
        $this->signIn(self::EMAIL, self::PASSWORD, 'session');
        self::assertResponseStatusCodeSame(204, 'Rejected attempts do not extend the delay.');
        self::assertResponseHasCookie('site_session');
    }

    public function testDelayDoublesWithEachFurtherFailureUpToTheWindow(): void
    {
        $this->registerUser();
        $this->failSignIns(10);

        foreach ([60, 120, 240] as $expectedDelay) {
            $this->clock->sleep($expectedDelay / 2);
            $this->signIn(self::EMAIL, self::WRONG);
            self::assertResponseStatusCodeSame(401);

            $this->signIn(self::EMAIL, self::PASSWORD);
            $this->assertDelayed($expectedDelay);
        }
    }

    public function testSuccessfulSignInResetsTheCounter(): void
    {
        $this->registerUser();
        $this->failSignIns(10);
        $this->clock->sleep(30);

        $this->signIn(self::EMAIL, self::PASSWORD);
        self::assertResponseIsSuccessful();

        $this->failSignIns(9);
        $this->signIn(self::EMAIL, self::PASSWORD);
        self::assertResponseIsSuccessful('Nine new failures after a success do not delay.');
    }

    public function testDelayEndsWhenFailuresLeaveTheFifteenMinuteWindow(): void
    {
        $this->registerUser();
        $this->failSignIns(10);

        $this->clock->sleep(15 * 60);

        $this->signIn(self::EMAIL, self::WRONG);
        self::assertResponseStatusCodeSame(401);
        $this->signIn(self::EMAIL, self::PASSWORD);
        self::assertResponseIsSuccessful();
    }

    public function testUnknownEmailIsCountedAndAnsweredLikeExistingOne(): void
    {
        $this->registerUser();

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
    }

    public function testCounterKeyIsTheNormalizedEmail(): void
    {
        $this->registerUser();

        for ($i = 1; $i <= 10; ++$i) {
            $this->signIn(0 === $i % 2 ? ' Player@EXAMPLE.com ' : self::EMAIL, self::WRONG);
            self::assertResponseStatusCodeSame(401);
        }

        $this->signIn('PLAYER@example.COM', self::PASSWORD);
        $this->assertDelayed(30);
    }

    public function testOtherAccountFromTheSameAddressIsNotDelayed(): void
    {
        $this->registerUser();
        $this->request('POST', '/api/v1/auth/register', ['email' => 'other@example.com', 'password' => self::PASSWORD]);
        self::assertResponseStatusCodeSame(201);
        $this->failSignIns(10);

        $this->signIn('other@example.com', self::PASSWORD);
        self::assertResponseIsSuccessful();
    }

    public function testValidationErrorsCsrfRejectionsAndBlockedAccountAreNotCounted(): void
    {
        $this->registerUser();
        $this->failSignIns(9);

        $this->signIn(self::EMAIL, '');
        self::assertResponseStatusCodeSame(422);
        $this->client->request('POST', '/api/v1/auth/session', server: $this->server($this->nextAddress(), csrf: false), content: $this->body(self::EMAIL, self::WRONG));
        self::assertResponseStatusCodeSame(403);
        self::assertSame('csrf_check_failed', $this->errorCode());

        $this->connection()->executeStatement('UPDATE users SET is_blocked = TRUE');
        $this->signIn(self::EMAIL, self::PASSWORD);
        self::assertResponseStatusCodeSame(403);
        self::assertSame('account_blocked', $this->errorCode());
        $this->connection()->executeStatement('UPDATE users SET is_blocked = FALSE');

        $this->signIn(self::EMAIL, self::PASSWORD);
        self::assertResponseIsSuccessful('Only the nine wrong passwords were counted.');
    }

    /**
     * A burst of attempts within one second: an attempt is counted before its password is checked
     * (atomicity of the Redis store is covered by RedisSignInAttemptStoreTest).
     */
    public function testBurstOfTwentyChecksAtMostTenPasswords(): void
    {
        $this->registerUser();

        $statuses = [];

        for ($i = 1; $i <= 20; ++$i) {
            $this->signIn(self::EMAIL, self::WRONG);
            $statuses[] = $this->client->getResponse()->getStatusCode();
        }

        self::assertCount(10, array_filter($statuses, static fn (int $status): bool => 401 === $status));
        self::assertCount(10, array_filter($statuses, static fn (int $status): bool => 429 === $status));
    }

    public function testPerIpLimitStillApplies(): void
    {
        $this->registerUser();

        for ($i = 1; $i <= 5; ++$i) {
            $this->client->request('POST', '/api/v1/auth/login', server: $this->server('198.51.100.250'), content: $this->body('user'.$i.'@example.com', self::WRONG));
            self::assertResponseStatusCodeSame(401);
        }

        $this->client->request('POST', '/api/v1/auth/login', server: $this->server('198.51.100.250'), content: $this->body(self::EMAIL, self::PASSWORD));
        self::assertResponseStatusCodeSame(429);
        self::assertSame('too_many_requests', $this->errorCode());
    }

    public function testUserAndAdministratorCountersAreSeparate(): void
    {
        $this->registerUser();
        static::getContainer()->get(CreateAdmin::class)->create(self::EMAIL, 'admin-password-12', AdminRole::Editor);

        $this->failSignIns(10);
        $this->client->request('POST', '/api/v1/admin/auth/login', server: $this->server($this->nextAddress()), content: $this->body(self::EMAIL, 'admin-password-12'));
        self::assertResponseIsSuccessful('User failures do not delay the administrator.');

        $this->clock->sleep(15 * 60);

        for ($i = 1; $i <= 10; ++$i) {
            $this->client->request('POST', '/api/v1/admin/auth/login', server: $this->server($this->nextAddress()), content: $this->body(self::EMAIL, self::WRONG));
            self::assertResponseStatusCodeSame(401);
        }

        $this->signIn(self::EMAIL, self::PASSWORD);
        self::assertResponseIsSuccessful('Administrator failures do not delay the user.');
    }

    public function testExistingSimplePasswordStillSignsIn(): void
    {
        $this->freezeTime();
        $this->request('POST', '/api/v1/auth/register', ['email' => self::EMAIL, 'password' => 'strong-password']);
        self::assertResponseStatusCodeSame(201);
        // A password set before T-092: the rule applies only to new passwords.
        $hash = static::getContainer()->get(PasswordHasher::class)->hash('12345678');
        $this->connection()->executeStatement('UPDATE users SET password_hash = ?', [$hash]);

        $this->signIn(self::EMAIL, '12345678');
        self::assertResponseIsSuccessful();
    }

    private function registerUser(): void
    {
        $this->freezeTime();
        $this->request('POST', '/api/v1/auth/register', ['email' => self::EMAIL, 'password' => self::PASSWORD]);
        self::assertResponseStatusCodeSame(201);
    }

    /**
     * Not in setUp(): the trait resets the clock in its own #[Before] hook.
     */
    private function freezeTime(): void
    {
        $clock = self::mockTime('2026-12-13 10:00:00');
        self::assertInstanceOf(MockClock::class, $clock);
        $this->clock = $clock;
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
            '/api/v1/auth/'.$endpoint,
            server: $this->server($this->nextAddress()),
            content: $this->body($email, $password),
        );
    }

    private function assertDelayed(int $retryAfter): void
    {
        self::assertResponseStatusCodeSame(429);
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
}
