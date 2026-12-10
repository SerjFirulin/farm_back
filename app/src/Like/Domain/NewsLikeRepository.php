<?php

declare(strict_types=1);

namespace App\Like\Domain;

use App\Like\Domain\Model\NewsLike;
use App\Shared\Domain\Exception\DomainConflict;

interface NewsLikeRepository
{
    /**
     * @throws DomainConflict when the user has already liked the news
     */
    public function add(NewsLike $like): void;
}
