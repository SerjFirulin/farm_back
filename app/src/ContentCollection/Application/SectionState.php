<?php

declare(strict_types=1);

namespace App\ContentCollection\Application;

use App\ContentCollection\Application\Section\CollectionSection;
use App\ContentCollection\Domain\Model\CollectionRunSection;

final readonly class SectionState
{
    /**
     * @param CollectionRunSection|null $lastRun the section in the newest finished run where it was executed
     */
    public function __construct(
        public CollectionSection $section,
        public bool $enabled,
        public ?\DateTimeImmutable $nextRunAt,
        public ?CollectionRunSection $lastRun,
    ) {
    }
}
