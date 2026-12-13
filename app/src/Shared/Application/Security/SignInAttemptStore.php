<?php

declare(strict_types=1);

namespace App\Shared\Application\Security;

/**
 * Times of recent sign-in attempts per key, shared by all application processes.
 */
interface SignInAttemptStore
{
    /**
     * Reads the attempt times of the key and stores the result of $change atomically:
     * a concurrent change of the same key makes $change run again on fresh data.
     *
     * @param \Closure(list<int>): (list<int>|null) $change     gets and returns times in milliseconds; null keeps the stored times
     * @param int                                   $ttlSeconds the key disappears after this time without changes
     */
    public function change(string $key, \Closure $change, int $ttlSeconds): void;

    public function forget(string $key): void;
}
