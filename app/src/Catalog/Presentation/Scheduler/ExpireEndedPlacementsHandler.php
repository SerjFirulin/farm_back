<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Scheduler;

use App\Catalog\Application\Expiration\ExpireEndedPlacements;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class ExpireEndedPlacementsHandler
{
    public function __construct(
        private ExpireEndedPlacements $expireEndedPlacements,
    ) {
    }

    public function __invoke(ExpireEndedPlacementsMessage $message): void
    {
        $this->expireEndedPlacements->run();
    }
}
