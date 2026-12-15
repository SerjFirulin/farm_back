<?php

declare(strict_types=1);

namespace App\ContentCollection\Domain\Model;

/**
 * What keeps a section from working, known without a run (no key of the AI service, wrong settings of the server).
 */
final readonly class SectionNotice
{
    public function __construct(
        public SectionReason $reason,
        public ?string $detail = null,
    ) {
    }
}
