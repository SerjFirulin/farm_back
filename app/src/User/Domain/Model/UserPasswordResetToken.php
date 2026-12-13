<?php

declare(strict_types=1);

namespace App\User\Domain\Model;

/**
 * One-time link for setting a new password. Only the hash of the token is stored;
 * a used or replaced token is deleted, so an existing unexpired token is valid.
 */
class UserPasswordResetToken
{
    private ?int $id = null;

    public function __construct(
        private User $user,
        private string $tokenHash,
        private \DateTimeImmutable $expiresAt,
        private \DateTimeImmutable $createdAt,
    ) {
    }

    public function id(): int
    {
        if (null === $this->id) {
            throw new \LogicException('Password reset token is not persisted yet.');
        }

        return $this->id;
    }

    public function user(): User
    {
        return $this->user;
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
