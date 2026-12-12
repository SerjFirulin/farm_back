<?php

declare(strict_types=1);

namespace App\User\Domain;

use App\User\Domain\Model\User;
use App\User\Domain\Model\UserPasswordResetToken;

interface UserPasswordResetTokenRepository
{
    public function add(UserPasswordResetToken $token): void;

    public function findByHash(string $tokenHash): ?UserPasswordResetToken;

    public function removeAllOfUser(User $user): void;

    /**
     * @return int number of removed tokens
     */
    public function removeExpired(\DateTimeImmutable $now): int;
}
