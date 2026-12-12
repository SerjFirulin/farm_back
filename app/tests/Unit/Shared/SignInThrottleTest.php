<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared;

use App\Shared\Application\Security\SignInThrottle;
use App\Shared\Application\Security\SignInThrottled;
use App\Tests\Support\InMemorySignInAttemptStore;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class SignInThrottleTest extends TestCase
{
    private const string ACCOUNT = 'admin@example.com';

    private MockClock $clock;

    private InMemorySignInAttemptStore $store;

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-12-12 10:00:00');
        $this->store = new InMemorySignInAttemptStore();
    }

    public function testTenFailuresPassAndTheNextAttemptWaits(): void
    {
        $throttle = $this->throttle();

        for ($i = 1; $i <= 10; ++$i) {
            $throttle->begin(self::ACCOUNT);
        }

        self::assertSame(30, $this->retryAfter($throttle));
    }

    /**
     * @return iterable<string, array{int, int}>
     */
    public static function delays(): iterable
    {
        yield '10 failures' => [10, 30];
        yield '11 failures' => [11, 60];
        yield '12 failures' => [12, 120];
        yield '13 failures' => [13, 240];
        yield '14 failures' => [14, 480];
        yield '15 failures, ceiling' => [15, 900];
        yield '40 failures, ceiling' => [40, 900];
    }

    #[DataProvider('delays')]
    public function testDelayDoublesFromThresholdUpToCeiling(int $failures, int $expectedDelay): void
    {
        $throttle = $this->throttle();
        $this->seed($throttle, $failures);

        self::assertSame($expectedDelay, $this->retryAfter($throttle));
    }

    public function testRetryAfterIsRoundedUpAndCountedFromTheLastFailure(): void
    {
        $throttle = $this->throttle();
        $this->seed($throttle, 10);

        $this->clock->sleep(29.001);
        self::assertSame(1, $this->retryAfter($throttle));

        $this->clock->sleep(0.999);
        $throttle->begin(self::ACCOUNT);
        $this->addToAssertionCount(1);
    }

    public function testRejectedAttemptIsNotCountedAndDoesNotExtendTheDelay(): void
    {
        $throttle = $this->throttle();
        $this->seed($throttle, 10);

        $this->clock->sleep(10);
        self::assertSame(20, $this->retryAfter($throttle));
        self::assertSame(20, $this->retryAfter($throttle));
        self::assertCount(10, $this->onlyStoredAttempts());
    }

    public function testFailuresOlderThanTheWindowAreDropped(): void
    {
        $throttle = $this->throttle();
        $this->seed($throttle, 10);

        $this->clock->sleep(900);
        $throttle->begin(self::ACCOUNT);

        self::assertCount(1, $this->onlyStoredAttempts());
    }

    public function testSuccessForgetsTheAccount(): void
    {
        $throttle = $this->throttle();
        $this->seed($throttle, 12);

        $throttle->succeeded(self::ACCOUNT);

        self::assertSame([], $this->store->attempts);
        $throttle->begin(self::ACCOUNT);
        self::assertCount(1, $this->onlyStoredAttempts());
    }

    public function testScopesAreSeparateAndAccountIsNotStoredInPlainText(): void
    {
        $admin = $this->throttle('admin');
        $user = $this->throttle('user');
        $this->seed($admin, 10);

        $user->begin(self::ACCOUNT);

        self::assertCount(2, $this->store->attempts);

        foreach (array_keys($this->store->attempts) as $key) {
            self::assertStringNotContainsString(self::ACCOUNT, $key);
            self::assertMatchesRegularExpression('/^(admin|user):[0-9a-f]{64}$/', $key);
        }
    }

    private function throttle(string $scope = 'admin'): SignInThrottle
    {
        return new SignInThrottle($this->store, $this->clock, $scope, 10, 900, 30, 900);
    }

    /**
     * Records failures one millisecond apart, without waiting for any delay.
     */
    private function seed(SignInThrottle $throttle, int $failures): void
    {
        $now = (int) $this->clock->now()->format('Uv');
        $times = [];

        for ($i = $failures - 1; $i >= 0; --$i) {
            $times[] = $now - $i;
        }

        $throttle->begin(self::ACCOUNT);
        $key = array_key_first($this->store->attempts);
        self::assertNotNull($key);
        $this->store->attempts[$key] = $times;
    }

    private function retryAfter(SignInThrottle $throttle): int
    {
        try {
            $throttle->begin(self::ACCOUNT);
        } catch (SignInThrottled $exception) {
            return $exception->retryAfterSeconds;
        }

        self::fail('The attempt was not delayed.');
    }

    /**
     * @return list<int>
     */
    private function onlyStoredAttempts(): array
    {
        self::assertCount(1, $this->store->attempts);

        return array_values($this->store->attempts)[0];
    }
}
