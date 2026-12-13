<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Security;

use App\Shared\Application\Security\SignInAttemptStore;

/**
 * Optimistic transaction (WATCH/MULTI/EXEC): a change made by another process between reading and writing
 * aborts the write, and the change is computed again on fresh data.
 */
final readonly class RedisSignInAttemptStore implements SignInAttemptStore
{
    private const int MAX_TRIES = 20;

    public function __construct(
        private \Redis $redis,
        private string $keyPrefix = 'sign_in_attempts:',
    ) {
    }

    public function change(string $key, \Closure $change, int $ttlSeconds): void
    {
        $redisKey = $this->keyPrefix.$key;

        for ($try = 1; $try <= self::MAX_TRIES; ++$try) {
            $this->redis->watch($redisKey);
            $attempts = $change($this->decode($this->redis->get($redisKey)));

            if (null === $attempts) {
                $this->redis->unwatch();

                return;
            }

            $this->redis->multi();
            $this->redis->set($redisKey, json_encode($attempts, \JSON_THROW_ON_ERROR), ['ex' => $ttlSeconds]);

            if (\is_array($this->redis->exec())) {
                return;
            }
        }

        throw new \RuntimeException(\sprintf('Sign-in attempts of "%s" keep changing concurrently.', $key));
    }

    public function forget(string $key): void
    {
        $this->redis->del($this->keyPrefix.$key);
    }

    /**
     * @return list<int>
     */
    private function decode(mixed $stored): array
    {
        if (!\is_string($stored)) {
            return [];
        }

        $decoded = json_decode($stored, true, flags: \JSON_THROW_ON_ERROR);

        if (!\is_array($decoded) || !array_is_list($decoded)) {
            throw new \UnexpectedValueException('Stored sign-in attempts are not a list.');
        }

        return array_map(
            static fn (mixed $at): int => \is_int($at) ? $at : throw new \UnexpectedValueException('Stored sign-in attempt time is not an integer.'),
            $decoded,
        );
    }
}
