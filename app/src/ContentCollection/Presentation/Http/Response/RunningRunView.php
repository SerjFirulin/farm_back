<?php

declare(strict_types=1);

namespace App\ContentCollection\Presentation\Http\Response;

use App\ContentCollection\Domain\Model\CollectionRun;
use App\ContentCollection\Domain\Model\RunTrigger;

final readonly class RunningRunView
{
    public function __construct(
        public int $id,
        public \DateTimeImmutable $startedAt,
        public RunTrigger $trigger,
        public bool $dryRun,
    ) {
    }

    public static function fromRun(CollectionRun $run): self
    {
        return new self($run->id(), $run->startedAt(), $run->trigger(), $run->isDryRun());
    }
}
