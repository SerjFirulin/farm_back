<?php

declare(strict_types=1);

namespace App\Admin\Domain\Model;

/**
 * A successful change made through the administration API. Request bodies are not stored.
 */
class AdminActionLogEntry
{
    private ?int $id = null;

    public function __construct(
        private ?Admin $admin,
        private string $method,
        private string $path,
        private int $statusCode,
        private \DateTimeImmutable $createdAt,
    ) {
    }

    public function id(): int
    {
        if (null === $this->id) {
            throw new \LogicException('Log entry is not persisted yet.');
        }

        return $this->id;
    }

    /**
     * Null when the administrator account was deleted.
     */
    public function admin(): ?Admin
    {
        return $this->admin;
    }

    public function method(): string
    {
        return $this->method;
    }

    public function path(): string
    {
        return $this->path;
    }

    public function statusCode(): int
    {
        return $this->statusCode;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
