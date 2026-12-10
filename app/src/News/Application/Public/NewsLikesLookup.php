<?php

declare(strict_types=1);

namespace App\News\Application\Public;

interface NewsLikesLookup
{
    /**
     * @param list<int> $newsIds
     *
     * @return list<int> those of $newsIds the user has liked
     */
    public function likedNewsIds(int $userId, array $newsIds): array;
}
