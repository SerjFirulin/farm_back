<?php

declare(strict_types=1);

namespace App;

use App\Admin\Presentation\Scheduler\RemoveExpiredAdminSignInFailuresMessage;
use App\Admin\Presentation\Scheduler\RemoveExpiredAdminTokensMessage;
use App\Catalog\Presentation\Scheduler\ExpireEndedPlacementsMessage;
use App\ContentCollection\Application\CollectionSchedule;
use App\ContentCollection\Presentation\Scheduler\CollectContentMessage;
use App\ContentCollection\Presentation\Scheduler\RemoveExpiredCollectionRunsMessage;
use App\User\Presentation\Scheduler\RemoveExpiredUserTokensMessage;
use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule as SymfonySchedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * Recurring jobs of all modules, processed by the "scheduler" container:
 * messenger:consume scheduler_default.
 */
#[AsSchedule]
final readonly class Schedule implements ScheduleProviderInterface
{
    public function __construct(
        private CacheInterface $cache,
    ) {
    }

    public function getSchedule(): SymfonySchedule
    {
        return (new SymfonySchedule())
            ->stateful($this->cache) // missed runs are executed after a worker restart
            ->processOnlyLastMissedRun(true)
            ->add(
                RecurringMessage::every('1 minute', new ExpireEndedPlacementsMessage()),
                RecurringMessage::every('1 hour', new RemoveExpiredUserTokensMessage()),
                RecurringMessage::every('1 hour', new RemoveExpiredAdminTokensMessage()),
                RecurringMessage::every('1 day', new RemoveExpiredAdminSignInFailuresMessage()),
                // 00:00, 06:00, 12:00 and 18:00 Moscow time (T-165).
                RecurringMessage::every(CollectionSchedule::PERIOD, new CollectContentMessage(), CollectionSchedule::firstRun()),
                RecurringMessage::every('1 day', new RemoveExpiredCollectionRunsMessage()),
            );
    }
}
