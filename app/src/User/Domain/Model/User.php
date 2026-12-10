<?php

declare(strict_types=1);

namespace App\User\Domain\Model;

class User
{
    private ?int $id = null;

    private string $email;

    private bool $blocked = false;

    private \DateTimeImmutable $createdAt;

    private \DateTimeImmutable $updatedAt;

    public function __construct(
        string $email,
        private string $passwordHash,
        \DateTimeImmutable $now,
    ) {
        $this->email = self::normalizeEmail($email);
        $this->createdAt = $now;
        $this->updatedAt = $now;
    }

    public static function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    public function id(): int
    {
        if (null === $this->id) {
            throw new \LogicException('User is not persisted yet.');
        }

        return $this->id;
    }

    public function email(): string
    {
        return $this->email;
    }

    public function passwordHash(): string
    {
        return $this->passwordHash;
    }

    public function isBlocked(): bool
    {
        return $this->blocked;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function block(\DateTimeImmutable $now): void
    {
        $this->blocked = true;
        $this->updatedAt = $now;
    }

    public function unblock(\DateTimeImmutable $now): void
    {
        $this->blocked = false;
        $this->updatedAt = $now;
    }

    public function changePasswordHash(string $passwordHash, \DateTimeImmutable $now): void
    {
        $this->passwordHash = $passwordHash;
        $this->updatedAt = $now;
    }
}
