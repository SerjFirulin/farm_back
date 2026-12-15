<?php

declare(strict_types=1);

namespace App\Tests\Unit\ContentCollection;

use App\Catalog\Presentation\Scheduler\ExpireEndedPlacementsMessage;
use App\ContentCollection\Application\CollectionSchedule;
use App\ContentCollection\Presentation\Scheduler\CollectContentMessage;
use App\Schedule;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Scheduler\Generator\MessageContext;
use Symfony\Component\Scheduler\Generator\MessageGenerator;
use Symfony\Component\Scheduler\Trigger\TriggerInterface;

/**
 * Content collection at 00:00, 06:00, 12:00 and 18:00 Moscow time whatever the timezone of PHP (T-165, К1.1, К1.2).
 */
final class CollectionScheduleTest extends TestCase
{
    private string $timezone;

    protected function setUp(): void
    {
        $this->timezone = date_default_timezone_get();
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->timezone);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function phpTimezones(): iterable
    {
        yield 'UTC as in the containers' => ['UTC'];
        yield 'Moscow' => ['Europe/Moscow'];
        yield 'with daylight saving time' => ['America/New_York'];
    }

    #[DataProvider('phpTimezones')]
    public function testFourRunsADayAtMoscowHoursAcrossMidnight(string $phpTimezone): void
    {
        date_default_timezone_set($phpTimezone);
        $trigger = $this->collectionTrigger();
        $run = new \DateTimeImmutable('2026-12-15 10:00:00+00:00');
        $moscow = [];
        $utc = [];

        for ($i = 0; $i < 8; ++$i) {
            $run = $trigger->getNextRunDate($run);
            self::assertNotNull($run);
            $moscow[] = $run->setTimezone(new \DateTimeZone('Europe/Moscow'))->format('Y-m-d H:i');
            $utc[] = $run->setTimezone(new \DateTimeZone('UTC'))->format('H:i');
        }

        self::assertSame([
            '2026-12-15 18:00', '2026-12-16 00:00', '2026-12-16 06:00', '2026-12-16 12:00',
            '2026-12-16 18:00', '2026-12-17 00:00', '2026-12-17 06:00', '2026-12-17 12:00',
        ], $moscow);
        self::assertSame(['15:00', '21:00', '03:00', '09:00', '15:00', '21:00', '03:00', '09:00'], $utc);
    }

    public function testNextRunShownOnTheScreenMatchesTheSchedule(): void
    {
        $trigger = $this->collectionTrigger();

        foreach (['2026-12-15 20:59:59', '2026-12-15 21:00:00', '2026-12-31 23:30:00', '2027-03-28 01:00:00'] as $time) {
            $at = new \DateTimeImmutable($time.'+00:00');

            self::assertEquals($trigger->getNextRunDate($at), CollectionSchedule::nextRunAfter($at), $time);
            self::assertSame('UTC', CollectionSchedule::nextRunAfter($at)->getTimezone()->getName());
        }
    }

    public function testSchedulerRunsCollectionAtItsTimeAndOnceAfterLongDowntime(): void
    {
        $clock = new MockClock('2026-12-15 08:59:30+00:00');
        $generator = new MessageGenerator(new Schedule(new ArrayAdapter()), 'default', $clock);

        self::assertSame([], $this->collected($generator), 'Starts without past runs.');

        $clock->modify('2026-12-15 09:00:00+00:00');
        self::assertSame(['2026-12-15 12:00 MSK'], $this->collected($generator));

        $clock->modify('2026-12-15 09:00:40+00:00');
        self::assertSame([], $this->collected($generator));

        // The worker is down for 25 hours: four runs are missed, one is executed.
        $clock->modify('2026-12-16 10:00:00+00:00');
        $messages = $this->messages($generator);
        self::assertSame(['2026-12-16 12:00 MSK'], $this->timesOf($messages, CollectContentMessage::class));
        self::assertCount(1, $this->timesOf($messages, ExpireEndedPlacementsMessage::class), 'Placement expiration also runs once, not for every missed minute.');

        $clock->modify('2026-12-16 15:00:00+00:00');
        self::assertSame(['2026-12-16 18:00 MSK'], $this->collected($generator));
    }

    private function collectionTrigger(): TriggerInterface
    {
        foreach ((new Schedule(new ArrayAdapter()))->getSchedule()->getRecurringMessages() as $recurring) {
            $context = new MessageContext('default', $recurring->getId(), $recurring->getTrigger(), new \DateTimeImmutable());

            foreach ($recurring->getMessages($context) as $message) {
                if ($message instanceof CollectContentMessage) {
                    return $recurring->getTrigger();
                }
            }
        }

        self::fail('The schedule has no content collection.');
    }

    /**
     * @return list<string> scheduled times (Moscow) of the yielded collection messages
     */
    private function collected(MessageGenerator $generator): array
    {
        return $this->timesOf($this->messages($generator), CollectContentMessage::class);
    }

    /**
     * @param list<array{string, object}> $messages
     * @param class-string                $class
     *
     * @return list<string>
     */
    private function timesOf(array $messages, string $class): array
    {
        return array_values(array_map(
            static fn (array $message): string => $message[0],
            array_filter($messages, static fn (array $message): bool => $message[1] instanceof $class),
        ));
    }

    /**
     * @return list<array{string, object}> scheduled time in Moscow and the message
     */
    private function messages(MessageGenerator $generator): array
    {
        $messages = [];

        foreach ($generator->getMessages() as $context => $message) {
            $messages[] = [$context->triggeredAt->setTimezone(new \DateTimeZone('Europe/Moscow'))->format('Y-m-d H:i').' MSK', $message];
        }

        return $messages;
    }
}
