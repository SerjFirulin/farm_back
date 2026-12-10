<?php

declare(strict_types=1);

namespace App\User\Domain;

use App\User\Domain\Model\User;
use App\User\Domain\Model\UserAccessToken;

interface UserAccessTokenRepository
{
    public function add(UserAccessToken $token): void;

    public function findById(int $id): ?UserAccessToken;

    public function findByHash(string $tokenHash): ?UserAccessToken;

    public function remove(UserAccessToken $token): void;

    public function removeAllOfUserExcept(User $user, int $keptTokenId): void;

    public function removeAllOfUser(User $user): void;

    /**
     * @return int number of removed tokens
     */
    public function removeExpired(\DateTimeImmutable $now): int;
}
