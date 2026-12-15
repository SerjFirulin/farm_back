<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Admin\Presentation\Scheduler\RemoveExpiredAdminSignInFailuresMessage;
use App\Admin\Presentation\Scheduler\RemoveExpiredAdminTokensMessage;
use App\Catalog\Presentation\Scheduler\ExpireEndedPlacementsMessage;
use App\ContentCollection\Presentation\Scheduler\CollectContentMessage;
use App\ContentCollection\Presentation\Scheduler\RemoveExpiredCollectionRunsMessage;
use App\Schedule;
use App\User\Presentation\Scheduler\RemoveExpiredUserTokensMessage;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Scheduler\Generator\MessageContext;

final class ScheduleTest extends TestCase
{
    public function testExpirationRunsEveryMinuteAndTokenCleanupHourly(): void
    {
        $messages = [];

        foreach ((new Schedule(new ArrayAdapter()))->getSchedule()->getRecurringMessages() as $recurring) {
            $context = new MessageContext('default', $recurring->getId(), $recurring->getTrigger(), new \DateTimeImmutable());

            foreach ($recurring->getMessages($context) as $message) {
                $messages[$message::class] = (string) $recurring->getTrigger();
            }
        }

        self::assertSame([
            ExpireEndedPlacementsMessage::class => 'every 1 minute',
            RemoveExpiredUserTokensMessage::class => 'every 1 hour',
            RemoveExpiredAdminTokensMessage::class => 'every 1 hour',
            RemoveExpiredAdminSignInFailuresMessage::class => 'every 1 day',
            CollectContentMessage::class => 'every 6 hours',
            RemoveExpiredCollectionRunsMessage::class => 'every 1 day',
        ], $messages);
    }
}
