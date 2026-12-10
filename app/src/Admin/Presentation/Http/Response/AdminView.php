<?php

declare(strict_types=1);

namespace App\Admin\Presentation\Http\Response;

use App\Admin\Domain\Model\Admin;
use App\Admin\Domain\Model\AdminRole;

final readonly class AdminView
{
    public function __construct(
        public int $id,
        public string $email,
        public AdminRole $role,
        public \DateTimeImmutable $createdAt,
    ) {
    }

    public static function fromAdmin(Admin $admin): self
    {
        return new self($admin->id(), $admin->email(), $admin->role(), $admin->createdAt());
    }
}
