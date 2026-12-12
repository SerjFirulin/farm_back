<?php

declare(strict_types=1);

namespace App\User\Application;

use App\Shared\Domain\Locale;

/**
 * Asynchronous sending of a reset link. The queue carries only the user id and the language:
 * the token is created by the worker, so it never lands in the queue storage or its logs.
 */
interface PasswordResetLinkQueue
{
    public function enqueue(int $userId, Locale $locale): void;
}
