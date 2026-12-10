<?php

declare(strict_types=1);

namespace App\Admin\Domain;

use App\Admin\Domain\Model\Admin;
use App\Admin\Domain\Model\AdminAccessToken;

interface AdminAccessTokenRepository
{
    public function add(AdminAccessToken $token): void;

    public function findById(int $id): ?AdminAccessToken;

    public function findByHash(string $tokenHash): ?AdminAccessToken;

    public function remove(AdminAccessToken $token): void;

    public function removeAllOfAdmin(Admin $admin): void;

    /**
     * @return int number of removed tokens
     */
    public function removeExpired(\DateTimeImmutable $now): int;
}
