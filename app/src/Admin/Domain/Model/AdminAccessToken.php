<?php

declare(strict_types=1);

namespace App\Admin\Domain\Model;

class AdminAccessToken
{
    private ?int $id = null;

    public function __construct(
        private Admin $admin,
        private string $tokenHash,
        private \DateTimeImmutable $expiresAt,
        private \DateTimeImmutable $createdAt,
    ) {
    }

    public function id(): int
    {
        if (null === $this->id) {
            throw new \LogicException('Access token is not persisted yet.');
        }

        return $this->id;
    }

    public function admin(): Admin
    {
        return $this->admin;
    }

    public function tokenHash(): string
    {
        return $this->tokenHash;
    }

    public function expiresAt(): \DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function isExpiredAt(\DateTimeImmutable $now): bool
    {
        return $this->expiresAt <= $now;
    }
}
