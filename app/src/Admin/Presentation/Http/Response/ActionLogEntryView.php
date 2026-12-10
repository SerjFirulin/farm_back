<?php

declare(strict_types=1);

namespace App\Admin\Presentation\Http\Response;

use App\Admin\Domain\Model\AdminActionLogEntry;

final readonly class ActionLogEntryView
{
    /**
     * @param array{id: int, email: string}|null $admin null when the account was deleted
     */
    public function __construct(
        public int $id,
        public ?array $admin,
        public string $method,
        public string $path,
        public int $statusCode,
        public \DateTimeImmutable $createdAt,
    ) {
    }

    public static function fromEntry(AdminActionLogEntry $entry): self
    {
        $admin = $entry->admin();

        return new self(
            $entry->id(),
            null === $admin ? null : ['id' => $admin->id(), 'email' => $admin->email()],
            $entry->method(),
            $entry->path(),
            $entry->statusCode(),
            $entry->createdAt(),
        );
    }
}
