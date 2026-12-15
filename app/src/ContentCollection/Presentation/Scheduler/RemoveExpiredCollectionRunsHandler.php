<?php

declare(strict_types=1);

namespace App\ContentCollection\Presentation\Scheduler;

use App\ContentCollection\Application\CollectionRunRetention;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class RemoveExpiredCollectionRunsHandler
{
    public function __construct(
        private CollectionRunRetention $retention,
    ) {
    }

    public function __invoke(RemoveExpiredCollectionRunsMessage $message): void
    {
        $this->retention->removeExpired();
    }
}
