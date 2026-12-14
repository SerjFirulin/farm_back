<?php

declare(strict_types=1);

namespace App\News\Application\Source;

use App\Catalog\Domain\Model\Game;

interface NewsSourceQueries
{
    /**
     * All news with a link to the original, whatever the status, the publication date and the way of creation.
     *
     * @param Game|null $game only the news of this game; all news when null
     *
     * @return list<NewsSource> ordered by id
     */
    public function withSourceUrl(?Game $game = null): array;
}
