<?php

declare(strict_types=1);

namespace App\ContentCollection\Application;

use App\ContentCollection\Application\Section\CollectionSection;
use App\ContentCollection\Domain\Model\CollectionRunSection;
use App\ContentCollection\Domain\Model\CollectionSwitch;
use App\ContentCollection\Domain\Model\SectionNotice;

final readonly class SectionState
{
    /**
     * @param CollectionRunSection|null $lastRun the section in the newest finished run where it was executed
     * @param CollectionSwitch|null     $paused  the switch of a section that switched itself off
     * @param SectionNotice|null        $notice  what keeps the section from working, known without a run
     */
    public function __construct(
        public CollectionSection $section,
        public bool $enabled,
        public ?\DateTimeImmutable $nextRunAt,
        public ?CollectionRunSection $lastRun,
        public ?CollectionSwitch $paused = null,
        public ?SectionNotice $notice = null,
    ) {
    }
}
