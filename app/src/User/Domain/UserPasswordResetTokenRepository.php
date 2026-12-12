<?php

declare(strict_types=1);

namespace App\User\Domain;

use App\User\Domain\Model\User;
use App\User\Domain\Model\UserPasswordResetToken;

interface UserPasswordResetTokenRepository
{
    public function add(UserPasswordResetToken $token): void;

    /**
     * Atomically deletes the unexpired token with this hash. A token that a concurrent unfinished transaction
     * is consuming is treated as missing, so one token is never consumed twice.
     *
     * @return int|null id of the token's user; null when there is no such usable token
     */
    public function consume(string $tokenHash, \DateTimeImmutable $now): ?int;

    public function removeAllOfUser(User $user): void;

    /**
     * @return int number of removed tokens
     */
    public function removeExpired(\DateTimeImmutable $now): int;
}
