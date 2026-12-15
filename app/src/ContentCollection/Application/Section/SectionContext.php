<?php

declare(strict_types=1);

namespace App\ContentCollection\Application\Section;

final readonly class SectionContext
{
    /**
     * @param bool               $dryRun   read the source and report, but write nothing
     * @param \DateTimeImmutable $deadline end of the time budget of the run; a section should not start new requests after it
     * @param int                $runId    the run: sections of one run share what is counted per run (feeds read, AI requests)
     */
    public function __construct(
        public bool $dryRun,
        public \DateTimeImmutable $deadline,
        public int $runId,
    ) {
    }
}
