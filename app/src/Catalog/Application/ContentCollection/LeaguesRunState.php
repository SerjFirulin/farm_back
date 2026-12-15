<?php

declare(strict_types=1);

namespace App\Catalog\Application\ContentCollection;

use App\ContentCollection\Domain\Model\SectionReason;

/**
 * What one execution of the section "leagues" has counted so far. Created for every execution, never shared.
 */
final class LeaguesRunState
{
    /** Records a dry run would have sent to the AI service. */
    public int $planned = 0;

    public int $invalidAnswers = 0;

    public bool $dailyLimitReached = false;

    /** The first failure of the AI service: no more requests in this run. */
    public ?SectionReason $failure = null;

    public ?string $failureDetail = null;

    /** @var array<int, true> cards changed in this run (in a dry run, that would be changed) */
    public array $changedInRun = [];

    /** @var array<string, string> game => its name, for the games whose card the source asks to change again within 24 hours */
    public array $changedRecently = [];

    /**
     * @param array<string, LeagueCard> $cards game => its card that may be changed, as it is now in this run
     */
    public function __construct(
        public array $cards,
    ) {
    }
}
