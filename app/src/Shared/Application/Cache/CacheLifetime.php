<?php

declare(strict_types=1);

namespace App\Shared\Application\Cache;

final class CacheLifetime
{
    /**
     * Seconds until the nearest scheduled change of the cached data, at most $maxSeconds and at least 1.
     */
    public static function until(int $maxSeconds, \DateTimeImmutable $now, ?\DateTimeImmutable ...$changes): int
    {
        $seconds = $maxSeconds;

        foreach ($changes as $change) {
            if (null !== $change) {
                $seconds = min($seconds, $change->getTimestamp() - $now->getTimestamp());
            }
        }

        return max(1, $seconds);
    }
}
