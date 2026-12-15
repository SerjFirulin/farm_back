<?php

declare(strict_types=1);

namespace App\ContentCollection\Application\Section;

final readonly class SectionContext
{
    /**
     * @param bool               $dryRun   read the source and report, but write nothing
     * @param \DateTimeImmutable $deadline end of the time budget of the run; a section should not start new requests after it
     */
    public function __construct(
        public bool $dryRun,
        public \DateTimeImmutable $deadline,
    ) {
    }
}
