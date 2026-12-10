<?php

declare(strict_types=1);

namespace App\User\Presentation\Http\Response;

use App\User\Domain\Model\User;

final readonly class UserAdminView
{
    public function __construct(
        public int $id,
        public string $email,
        public bool $isBlocked,
        public \DateTimeImmutable $createdAt,
    ) {
    }

    public static function fromUser(User $user): self
    {
        return new self($user->id(), $user->email(), $user->isBlocked(), $user->createdAt());
    }
}
