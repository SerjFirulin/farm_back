<?php

declare(strict_types=1);

namespace App\Catalog\Application\Public;

interface ServerLikesLookup
{
    /**
     * @param list<int> $serverIds
     *
     * @return list<int> those of $serverIds the user has liked
     */
    public function likedServerIds(int $userId, array $serverIds): array;
}
