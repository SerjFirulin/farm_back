<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\ContentCollection\Application\Section\CollectionSection;
use App\ContentCollection\Application\Section\SectionContext;
use App\ContentCollection\Domain\Model\SectionNotice;
use App\ContentCollection\Domain\Model\SectionResult;

/**
 * A content collection section whose outcome is set by the test; it remembers the contexts it was called with.
 */
final class ScriptedCollectionSection implements CollectionSection
{
    /** @var list<SectionContext> */
    public array $calls = [];

    /**
     * @param \Closure(SectionContext): SectionResult $collect
     */
    public function __construct(
        private readonly string $code,
        private readonly int $position,
        private readonly \Closure $collect,
    ) {
    }

    public function code(): string
    {
        return $this->code;
    }

    public function name(): string
    {
        return 'Раздел '.$this->code;
    }

    public function source(): string
    {
        return 'example.test';
    }

    public function position(): int
    {
        return $this->position;
    }

    public function limitPerRun(): ?int
    {
        return null;
    }

    public function notice(): ?SectionNotice
    {
        return null;
    }

    public function collect(SectionContext $context): SectionResult
    {
        $this->calls[] = $context;

        return ($this->collect)($context);
    }
}
