<?php

declare(strict_types=1);

namespace App\ContentCollection\Presentation\Scheduler;

use App\ContentCollection\Application\ContentCollector;
use App\ContentCollection\Domain\Model\RunTrigger;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class CollectContentHandler
{
    public function __construct(
        private ContentCollector $collector,
    ) {
    }

    public function __invoke(CollectContentMessage $message): void
    {
        $this->collector->collect(RunTrigger::Schedule, false);
    }
}
