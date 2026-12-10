<?php

declare(strict_types=1);

namespace App\Like\Domain\Model;

use App\News\Domain\Model\News;
use App\User\Domain\Model\User;

/**
 * A vote of one registered user for one news item. The displayed counter is News::likesCount().
 */
class NewsLike
{
    private ?int $id = null;

    public function __construct(
        private User $user,
        private News $news,
        private \DateTimeImmutable $createdAt,
    ) {
    }

    public function user(): User
    {
        return $this->user;
    }

    public function news(): News
    {
        return $this->news;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
