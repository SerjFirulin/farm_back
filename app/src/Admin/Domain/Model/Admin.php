<?php

declare(strict_types=1);

namespace App\Admin\Domain\Model;

class Admin
{
    private ?int $id = null;

    private string $email;

    private \DateTimeImmutable $createdAt;

    private \DateTimeImmutable $updatedAt;

    /**
     * Trusted device cookies carry the generation they were issued in; a cookie of an older one is revoked.
     */
    private int $trustedDeviceGeneration = 0;

    public function __construct(
        string $email,
        private string $passwordHash,
        private AdminRole $role,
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
            throw new \LogicException('Admin is not persisted yet.');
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

    public function role(): AdminRole
    {
        return $this->role;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function changeRole(AdminRole $role, \DateTimeImmutable $now): void
    {
        $this->role = $role;
        $this->updatedAt = $now;
    }

    public function trustedDeviceGeneration(): int
    {
        return $this->trustedDeviceGeneration;
    }

    /**
     * A new password also revokes all trusted devices: if the password leaked, their cookies may have leaked too.
     */
    public function changePasswordHash(string $passwordHash, \DateTimeImmutable $now): void
    {
        $this->passwordHash = $passwordHash;
        ++$this->trustedDeviceGeneration;
        $this->updatedAt = $now;
    }
}
