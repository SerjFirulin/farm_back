<?php

declare(strict_types=1);

namespace App\News\Application\ContentCollection;

use App\Catalog\Domain\Model\Game;
use App\ContentCollection\Domain\Model\SectionReason;

/**
 * What one execution of the section "news" has counted so far. Created for every execution, never shared.
 */
final class NewsRunState
{
    public int $published = 0;

    /** Records a dry run would have sent to the AI service. */
    public int $planned = 0;

    public int $invalidAnswers = 0;

    public bool $dailyLimitReached = false;

    /** The first failure of the AI service: no more requests in this run. */
    public ?SectionReason $failure = null;

    public ?string $failureDetail = null;

    /** @var array<string, Game|null> slug => game of the catalog */
    public array $games = [];

    /**
     * @param array<string, int> $linkedSources  comparison key of the source address => id of a news of any status
     * @param array<string, int> $publishedToday game => news published by the section since 00:00 Moscow time
     */
    public function __construct(
        public array $linkedSources,
        public array $publishedToday,
    ) {
    }
}
