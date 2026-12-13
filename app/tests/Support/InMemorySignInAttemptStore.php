<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Shared\Application\Security\SignInAttemptStore;

final class InMemorySignInAttemptStore implements SignInAttemptStore
{
    /** @var array<string, list<int>> */
    public array $attempts = [];

    public function change(string $key, \Closure $change, int $ttlSeconds): void
    {
        $changed = $change($this->attempts[$key] ?? []);

        if (null !== $changed) {
            $this->attempts[$key] = $changed;
        }
    }

    public function forget(string $key): void
    {
        unset($this->attempts[$key]);
    }
}
