<?php

declare(strict_types=1);

namespace App\Like\Domain;

use App\Like\Domain\Model\ServerLike;
use App\Shared\Domain\Exception\DomainConflict;

interface ServerLikeRepository
{
    /**
     * @throws DomainConflict when the user has already liked the server
     */
    public function add(ServerLike $like): void;
}
