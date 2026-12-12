<?php

declare(strict_types=1);

namespace App\Shared\Application\Security;

use Psr\Clock\ClockInterface;

/**
 * Growing delay after failed sign-ins for one account, whatever the client address.
 *
 * Within the sliding window, from the threshold-th failure on the next attempt is allowed only
 * firstDelay * 2^(failures - threshold) seconds after the last failure, at most maxDelay; there is no permanent lock.
 * An attempt is recorded before the password is checked and the record is dropped on success, so parallel requests
 * cannot pass the gate together. One instance serves one scope (e.g. admin or site user sign-in) with its own numbers.
 */
final readonly class SignInThrottle
{
    public function __construct(
        private SignInAttemptStore $store,
        private ClockInterface $clock,
        private string $scope,
        private int $threshold,
        private int $windowSeconds,
        private int $firstDelaySeconds,
        private int $maxDelaySeconds,
    ) {
        if ($threshold < 1 || $windowSeconds < 1 || $firstDelaySeconds < 1 || $maxDelaySeconds < $firstDelaySeconds) {
            throw new \InvalidArgumentException('Invalid sign-in throttle settings.');
        }
    }

    /**
     * Counts the attempt as failed until succeeded() is called for the same account.
     *
     * @param string $account normalized account identifier, e.g. a lowercased email
     *
     * @throws SignInThrottled while the delay lasts; such an attempt is not counted
     */
    public function begin(string $account): void
    {
        $now = $this->nowMilliseconds();
        $retryAfter = null;

        $this->store->change(
            $this->key($account),
            function (array $attempts) use ($now, &$retryAfter): ?array {
                $recent = array_values(array_filter(
                    $attempts,
                    fn (int $at): bool => $at > $now - $this->windowSeconds * 1000,
                ));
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
    }

    public function succeeded(string $account): void
    {
        $this->store->forget($this->key($account));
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

    /**
     * The account identifier is hashed: it may be a mistyped password and must not be kept as is.
     */
    private function key(string $account): string
    {
        return $this->scope.':'.hash('sha256', $account);
    }

    private function nowMilliseconds(): int
    {
        return (int) $this->clock->now()->format('Uv');
    }
}
