<?php

declare(strict_types=1);

namespace App\Shared\Application\Security;

use Psr\Clock\ClockInterface;

/**
 * Growing delay after failed sign-ins for one key (an account or a trusted device), whatever the client address.
 *
 * Within the sliding window, from the threshold-th failure on the next attempt is allowed only
 * firstDelay * 2^(failures - threshold) seconds after the last failure, at most maxDelay; there is no permanent lock.
 * An attempt is recorded before the password is checked, so parallel requests cannot pass the gate together;
 * a successful attempt is then withdrawn (succeeded) or the whole key is reset (reset).
 * One instance serves one scope (e.g. admin accounts or admin devices) with its own numbers.
 */
final readonly class SignInThrottle
{
    /**
     * @param string $secret keys are stored as an HMAC with it: an entered email may be a mistyped password
     */
    public function __construct(
        private SignInAttemptStore $store,
        private ClockInterface $clock,
        private string $scope,
        private int $threshold,
        private int $windowSeconds,
        private int $firstDelaySeconds,
        private int $maxDelaySeconds,
        #[\SensitiveParameter]
        private string $secret,
    ) {
        if ($threshold < 1 || $windowSeconds < 1 || $firstDelaySeconds < 1 || $maxDelaySeconds < $firstDelaySeconds) {
            throw new \InvalidArgumentException('Invalid sign-in throttle settings.');
        }

        // Failures leave the window before a longer delay would end, so the ceiling would silently not apply.
        if ($maxDelaySeconds > $windowSeconds) {
            throw new \InvalidArgumentException('The maximum sign-in delay must not exceed the window.');
        }

        if ('' === $secret) {
            throw new \InvalidArgumentException('The sign-in throttle needs a secret.');
        }
    }

    /**
     * Counts the attempt as failed until succeeded() or reset() is called.
     *
     * @param string $key normalized identifier, e.g. a lowercased email
     *
     * @return int the attempt, to be passed to succeeded()
     *
     * @throws SignInThrottled while the delay lasts; such an attempt is not counted
     */
    public function begin(string $key): int
    {
        $now = $this->nowMilliseconds();
        $retryAfter = null;

        $this->store->change(
            $this->storeKey($key),
            function (array $attempts) use ($now, &$retryAfter): ?array {
                $recent = $this->recent($attempts, $now);
                $retryAfter = $this->retryAfterSeconds($recent, $now);

                if (null !== $retryAfter) {
                    return null;
                }

                $recent[] = $now;

                return $recent;
            },
            $this->windowSeconds,
        );

        if (null !== $retryAfter) {
            throw new SignInThrottled($retryAfter);
        }

        return $now;
    }

    /**
     * Withdraws only this attempt: other failures of the key stay until they leave the window,
     * so a successful sign-in does not change what other clients see.
     */
    public function succeeded(string $key, int $attempt): void
    {
        $now = $this->nowMilliseconds();

        $this->store->change(
            $this->storeKey($key),
            function (array $attempts) use ($attempt, $now): ?array {
                $index = array_search($attempt, $attempts, true);

                if (false === $index) {
                    return null;
                }

                unset($attempts[$index]);

                return $this->recent($attempts, $now);
            },
            $this->windowSeconds,
        );
    }

    /**
     * Forgets all failures of the key.
     */
    public function reset(string $key): void
    {
        $this->store->forget($this->storeKey($key));
    }

    /**
     * @param array<int> $attempts
     *
     * @return list<int>
     */
    private function recent(array $attempts, int $now): array
    {
        return array_values(array_filter(
            $attempts,
            fn (int $at): bool => $at > $now - $this->windowSeconds * 1000,
        ));
    }

    /**
     * @param list<int> $failures times in milliseconds within the window
     */
    private function retryAfterSeconds(array $failures, int $now): ?int
    {
        $count = \count($failures);

        if ([] === $failures || $count < $this->threshold) {
            return null;
        }

        $doublings = min($count - $this->threshold, 30);
        $delaySeconds = min($this->firstDelaySeconds * 2 ** $doublings, $this->maxDelaySeconds);
        $allowedAt = max($failures) + $delaySeconds * 1000;

        if ($now >= $allowedAt) {
            return null;
        }

        return max(1, (int) ceil(($allowedAt - $now) / 1000));
    }

    private function storeKey(string $key): string
    {
        return $this->scope.':'.hash_hmac('sha256', $this->scope.':'.$key, $this->secret);
    }

    private function nowMilliseconds(): int
    {
        return (int) $this->clock->now()->format('Uv');
    }
}
