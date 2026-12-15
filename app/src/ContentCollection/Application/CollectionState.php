<?php

declare(strict_types=1);

namespace App\ContentCollection\Application;

use App\ContentCollection\Domain\Model\CollectionRun;

/**
 * State of content collection for the admin screen and the status command.
 */
final readonly class CollectionState
{
    /**
     * @param list<SectionState> $sections in the order of execution
     */
    public function __construct(
        public bool $enabled,
        public ?\DateTimeImmutable $nextRunAt,
        public ?CollectionRun $runningRun,
        public array $sections,
    ) {
    }
}
