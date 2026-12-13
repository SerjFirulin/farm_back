<?php

declare(strict_types=1);

namespace App\Tests\Integration\Shared;

use App\Shared\Infrastructure\Security\RedisSignInAttemptStore;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\RedisAdapter;

/**
 * Runs against the Redis of REDIS_URL. Every test uses its own random key prefix and removes its keys,
 * so it neither sees nor leaves counters of the application or of other tests.
 */
final class RedisSignInAttemptStoreTest extends TestCase
{
    private \Redis $redis;

    private string $prefix;

    protected function setUp(): void
    {
        $this->redis = $this->connect();
        $this->prefix = 'test:sign_in_attempts:'.bin2hex(random_bytes(8)).':';
    }

    protected function tearDown(): void
    {
        $keys = $this->redis->keys($this->prefix.'*');

        if (\is_array($keys) && [] !== $keys) {
            $this->redis->del($keys);
        }
    }

    public function testStoresChangedTimesWithTtlAndKeepsThemWhenChangeReturnsNull(): void
    {
        $store = new RedisSignInAttemptStore($this->redis, $this->prefix);

        $store->change('admin:a', static fn (array $times): array => [...$times, 1000], 900);
        $store->change('admin:a', static fn (array $times): ?array => null, 900);
        $store->change('admin:a', static fn (array $times): array => [...$times, 2000], 900);

        self::assertSame('[1000,2000]', $this->redis->get($this->prefix.'admin:a'));
        $ttl = $this->redis->ttl($this->prefix.'admin:a');
        self::assertIsInt($ttl);
        self::assertGreaterThan(890, $ttl);
    }

    public function testForgetRemovesTheKey(): void
    {
        $store = new RedisSignInAttemptStore($this->redis, $this->prefix);
        $store->change('admin:a', static fn (array $times): array => [1000], 900);

        $store->forget('admin:a');

        $seen = null;
        $store->change('admin:a', static function (array $times) use (&$seen): ?array {
            $seen = $times;

            return null;
        }, 900);
        self::assertSame([], $seen);
    }

    public function testConcurrentChangeMakesTheChangeRunAgainOnFreshData(): void
    {
        $store = new RedisSignInAttemptStore($this->redis, $this->prefix);
        $other = new RedisSignInAttemptStore($this->connect(), $this->prefix);
        $runs = [];

        $store->change('admin:a', function (array $times) use (&$runs, $other): array {
            $runs[] = $times;

            if (1 === \count($runs)) {
                $other->change('admin:a', static fn (array $current): array => [...$current, 500], 900);
            }

            return [...$times, 1000];
        }, 900);

        self::assertSame([[], [500]], $runs);
        self::assertSame('[500,1000]', $this->redis->get($this->prefix.'admin:a'));
    }

    private function connect(): \Redis
    {
        $dsn = $_SERVER['REDIS_URL'] ?? $_ENV['REDIS_URL'] ?? null;
        self::assertIsString($dsn, 'REDIS_URL is not set.');

        $redis = RedisAdapter::createConnection($dsn);
        self::assertInstanceOf(\Redis::class, $redis);

        return $redis;
    }
}
