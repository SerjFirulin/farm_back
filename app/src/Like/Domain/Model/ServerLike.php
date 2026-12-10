<?php

declare(strict_types=1);

namespace App\Like\Domain\Model;

use App\Catalog\Domain\Model\Server;
use App\User\Domain\Model\User;

/**
 * A vote of one registered user for one server. The displayed counter is Server::likesCount(),
 * which the administrator may correct independently of these records.
 */
class ServerLike
{
    private ?int $id = null;

    public function __construct(
        private User $user,
        private Server $server,
        private \DateTimeImmutable $createdAt,
    ) {
    }

    public function user(): User
    {
        return $this->user;
    }

    public function server(): Server
    {
        return $this->server;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
