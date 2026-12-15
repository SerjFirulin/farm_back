<?php

declare(strict_types=1);

namespace App\Tests\Functional\ContentCollection;

use App\ContentCollection\Application\CollectionRunRetention;
use App\ContentCollection\Application\ContentCollector;
use App\ContentCollection\Application\Section\SectionContext;
use App\ContentCollection\Domain\Model\CollectedItem;
use App\ContentCollection\Domain\Model\CollectionRun;
use App\ContentCollection\Domain\Model\EntityRef;
use App\ContentCollection\Domain\Model\ItemReason;
use App\ContentCollection\Domain\Model\RunStatus;
use App\ContentCollection\Domain\Model\RunTrigger;
use App\ContentCollection\Domain\Model\SectionReason;
use App\ContentCollection\Domain\Model\SectionResult;
use App\ContentCollection\Domain\Model\SectionStatus;
use App\Tests\Support\ScriptedCollectionSection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Runs of content collection: overlap, abandoned runs, switches, failures of sections and the time budget (T-165).
 */
final class ContentCollectorTest extends ContentCollectionTestCase
{
    /** Started from inside a section to overlap with the running run. */
    private ?ContentCollector $nestedCollector = null;

    private ?CollectionRun $nestedRun = null;

    public function testEnabledSectionsRunInOrderAndTheirItemsAreRecorded(): void
    {
        $this->switchOn('all', 'alpha', 'beta');
        $alpha = new ScriptedCollectionSection('alpha', 2, static fn (): SectionResult => SectionResult::ok(3, [
            CollectedItem::added('Server A', '1.2.3.4:27015', 'https://example.test/server/1', EntityRef::server(7)),
            CollectedItem::skipped(new ItemReason('already_in_catalog', 'Уже в каталоге'), 'Server B', '1.2.3.5:27015', null, EntityRef::server(3)),
            CollectedItem::skipped(ItemReason::limit(5), 'Server C', null, 'javascript:alert(1)'),
        ]));
        $beta = new ScriptedCollectionSection('beta', 1, static fn (): SectionResult => SectionResult::skipped(new SectionReason('group_inactive', 'Группа выключена')));

        $run = $this->collector([$alpha, $beta])->collect(RunTrigger::Schedule, false);

        self::assertSame(RunStatus::Ok, $run->status(), 'A skipped section is not an error.');
        self::assertSame(['beta', 'alpha'], array_map(static fn ($section): string => $section->code(), $run->sections()));
        self::assertSame([1, 2], [$run->added(), $run->skipped()]);
        self::assertFalse($alpha->calls[0]->dryRun);
        self::assertEquals(new \DateTimeImmutable('2026-12-15 09:10:00+00:00'), $alpha->calls[0]->deadline);

        $row = $this->runRow($run->id());
        self::assertSame(['schedule', 'ok', false, '2026-12-15 09:00:00', '2026-12-15 09:00:00'], [$row['triggered_by'], $row['status'], $row['dry_run'], $row['started_at'], $row['finished_at']]);

        $items = $run->section('alpha')->items();
        self::assertNull($items[2]->sourceUrl, 'Only http(s) links are kept.');
        self::assertSame(['already_in_catalog' => 1, 'limit' => 1], $run->section('alpha')->skippedByReason());
    }

    public function testRunStartedWhileAnotherIsGoingIsSkippedWithItsNumber(): void
    {
        $this->switchOn('all', 'alpha');
        $alpha = new ScriptedCollectionSection('alpha', 1, function (): SectionResult {
            self::assertInstanceOf(ContentCollector::class, $this->nestedCollector);
            $this->nestedRun = $this->nestedCollector->collect(RunTrigger::Manual, true);

            return SectionResult::ok(0, []);
        });
        $this->nestedCollector = $this->collector([$alpha]);

        $outer = $this->nestedCollector->collect(RunTrigger::Schedule, false);

        $inner = $this->nestedRun;
        self::assertInstanceOf(CollectionRun::class, $inner);
        self::assertSame(RunStatus::Skipped, $inner->status());
        self::assertSame('already_running', $inner->reason()?->value);
        self::assertSame($outer->id(), $inner->blockingRunId());
        self::assertSame(\sprintf('Пропущен: идёт запуск №%d', $outer->id()), $inner->reason()->text($inner->blockingRunId()));
        self::assertCount(1, $alpha->calls, 'The skipped run executed nothing.');
        self::assertSame(RunStatus::Ok, $outer->status());
    }

    public function testDatabaseAllowsOnlyOneRunningRun(): void
    {
        $this->connection()->executeStatement("INSERT INTO content_collection_runs (started_at, triggered_by, dry_run, status) VALUES (NOW(), 'manual', false, 'running')");

        $this->expectException(UniqueConstraintViolationException::class);
        $this->connection()->executeStatement("INSERT INTO content_collection_runs (started_at, triggered_by, dry_run, status) VALUES (NOW(), 'manual', false, 'running')");
    }

    public function testRunOlderThanThirtyMinutesIsAbandonedAndDoesNotBlock(): void
    {
        $this->switchOn('all', 'alpha');
        $staleId = $this->insertRunningRun('2026-12-15 08:29:59', ['alpha' => 'running', 'beta' => 'pending', 'gamma' => 'ok']);
        $alpha = new ScriptedCollectionSection('alpha', 1, static fn (): SectionResult => SectionResult::ok(0, []));

        $run = $this->collector([$alpha])->collect(RunTrigger::Schedule, false);

        self::assertSame(RunStatus::Ok, $run->status());
        $stale = $this->runRow($staleId);
        self::assertSame(['abandoned', 'abandoned', null], [$stale['status'], $stale['reason'], $stale['finished_at']]);
        self::assertSame(
            [['alpha', 'failed', 'run_abandoned'], ['beta', 'failed', 'run_abandoned'], ['gamma', 'ok', null]],
            $this->connection()->fetchAllNumeric('SELECT code, status, reason_code FROM content_collection_run_sections WHERE run_id = ? ORDER BY position', [$staleId]),
        );
    }

    public function testRunYoungerThanThirtyMinutesStillBlocks(): void
    {
        $this->switchOn('all', 'alpha');
        $runningId = $this->insertRunningRun('2026-12-15 08:30:00', ['alpha' => 'running']);

        $run = $this->collector([new ScriptedCollectionSection('alpha', 1, static fn (): SectionResult => SectionResult::ok(0, []))])->collect(RunTrigger::Manual, false);

        self::assertSame([RunStatus::Skipped, $runningId], [$run->status(), $run->blockingRunId()]);
        self::assertSame('running', $this->runRow($runningId)['status']);
    }

    public function testSwitchesAreReadAtTheStartOfEveryRun(): void
    {
        $alpha = new ScriptedCollectionSection('alpha', 1, static fn (): SectionResult => SectionResult::ok(0, []));
        $beta = new ScriptedCollectionSection('beta', 2, static fn (): SectionResult => SectionResult::ok(0, []));
        $collector = $this->collector([$alpha, $beta]);

        $this->switchOn('alpha', 'beta');
        $run = $collector->collect(RunTrigger::Schedule, false);
        self::assertSame([RunStatus::Skipped, 'collection_disabled', []], [$run->status(), $run->reason()?->value, $run->sections()], 'No switch record means off.');

        $this->switchOn('all');
        $this->switchOff('alpha', 'beta');
        $run = $collector->collect(RunTrigger::Schedule, false);
        self::assertSame([RunStatus::Skipped, 'all_sections_disabled'], [$run->status(), $run->reason()?->value]);

        $this->switchOn('beta');
        $run = $collector->collect(RunTrigger::Schedule, false);
        self::assertSame(RunStatus::Ok, $run->status());
        self::assertSame([SectionStatus::Disabled, 'section_disabled', 'Раздел выключен'], [$run->section('alpha')->status(), $run->section('alpha')->reason()?->code, $run->section('alpha')->reason()?->text]);
        self::assertSame(SectionStatus::Ok, $run->section('beta')->status());
        self::assertCount(0, $alpha->calls);
        self::assertCount(1, $beta->calls);
    }

    public function testFailedAndCrashedSectionsDoNotStopTheOthers(): void
    {
        $this->switchOn('all', 'alpha', 'beta', 'gamma');
        $alpha = new ScriptedCollectionSection('alpha', 1, static fn (): SectionResult => SectionResult::failed(SectionReason::sourceHttpError(), 'example.test answered with HTTP 503.'));
        $beta = new ScriptedCollectionSection('beta', 2, static function (): SectionResult {
            throw new \RuntimeException('Defect of the section.');
        });
        $gamma = new ScriptedCollectionSection('gamma', 3, static fn (): SectionResult => SectionResult::ok(1, [CollectedItem::added('Server', null, null, null)]));

        $run = $this->collector([$alpha, $beta, $gamma])->collect(RunTrigger::Schedule, false);

        self::assertSame(RunStatus::Partial, $run->status());
        self::assertSame(['source_http_error', 'example.test answered with HTTP 503.'], [$run->section('alpha')->reason()?->code, $run->section('alpha')->detail()]);
        self::assertSame([SectionStatus::Failed, 'internal_error'], [$run->section('beta')->status(), $run->section('beta')->reason()?->code]);
        self::assertSame([SectionStatus::Ok, 1], [$run->section('gamma')->status(), $run->added()]);
    }

    public function testSectionThatBrokeTheUnitOfWorkLeavesNothingBehindAndTheRunGoesOn(): void
    {
        $this->switchOn('all', 'alpha', 'beta');
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $alpha = new ScriptedCollectionSection('alpha', 1, static function () use ($entityManager): SectionResult {
            $entityManager->close();

            throw new \RuntimeException('The section transaction failed.');
        });
        $beta = new ScriptedCollectionSection('beta', 2, static fn (): SectionResult => SectionResult::ok(0, []));

        $run = $this->collector([$alpha, $beta])->collect(RunTrigger::Schedule, false);

        self::assertSame(RunStatus::Partial, $run->status());
        self::assertSame(
            [['alpha', 'failed', 'internal_error'], ['beta', 'ok', null]],
            $this->connection()->fetchAllNumeric('SELECT code, status, reason_code FROM content_collection_run_sections WHERE run_id = ? ORDER BY position', [$run->id()]),
        );
        self::assertSame('partial', $this->runRow($run->id())['status']);
    }

    public function testRunWhereEverySectionFailedIsFailed(): void
    {
        $this->switchOn('all', 'alpha');
        $alpha = new ScriptedCollectionSection('alpha', 1, static fn (): SectionResult => SectionResult::failed(SectionReason::sourceUnavailable()));

        $run = $this->collector([$alpha])->collect(RunTrigger::Schedule, false);

        self::assertSame([RunStatus::Failed, null], [$run->status(), $run->reason()]);
    }

    public function testSectionsAfterTheTimeBudgetFailWithoutRunning(): void
    {
        $this->switchOn('all', 'alpha', 'beta', 'gamma');
        $alpha = new ScriptedCollectionSection('alpha', 1, function (SectionContext $context): SectionResult {
            $this->clock->sleep(600);

            return SectionResult::ok(0, []);
        });
        $beta = new ScriptedCollectionSection('beta', 2, static fn (): SectionResult => SectionResult::ok(0, []));
        $gamma = new ScriptedCollectionSection('gamma', 3, static fn (): SectionResult => SectionResult::ok(0, []));

        $run = $this->collector([$alpha, $beta, $gamma])->collect(RunTrigger::Schedule, false);

        self::assertSame(RunStatus::Partial, $run->status());
        self::assertSame(SectionStatus::Ok, $run->section('alpha')->status());

        foreach (['beta', 'gamma'] as $code) {
            $section = $run->section($code);
            self::assertSame([SectionStatus::Failed, 'time_budget', null, null], [$section->status(), $section->reason()?->code, $section->startedAt(), $section->finishedAt()]);
        }

        self::assertCount(0, $beta->calls);
        self::assertSame(600, $run->finishedAt()?->getTimestamp() - $run->startedAt()->getTimestamp());
    }

    public function testDryRunIsRecordedAsSuch(): void
    {
        $this->switchOn('all', 'alpha');
        $alpha = new ScriptedCollectionSection('alpha', 1, static fn (SectionContext $context): SectionResult => SectionResult::ok(1, [CollectedItem::added('Server', null, null, null)]));

        $run = $this->collector([$alpha])->collect(RunTrigger::Manual, true, ['alpha']);

        self::assertTrue($alpha->calls[0]->dryRun);
        self::assertSame(['manual', true, 1], [$this->runRow($run->id())['triggered_by'], $this->runRow($run->id())['dry_run'], $run->added()]);
    }

    public function testOnlyTheRequestedSectionsRun(): void
    {
        $this->switchOn('all', 'alpha', 'beta');
        $alpha = new ScriptedCollectionSection('alpha', 1, static fn (): SectionResult => SectionResult::ok(0, []));
        $beta = new ScriptedCollectionSection('beta', 2, static fn (): SectionResult => SectionResult::ok(0, []));

        $run = $this->collector([$alpha, $beta])->collect(RunTrigger::Manual, false, ['beta']);

        self::assertSame(['beta'], array_map(static fn ($section): string => $section->code(), $run->sections()));
        self::assertCount(0, $alpha->calls);
    }

    public function testFinishedRunsAreKeptForNinetyDays(): void
    {
        $old = $this->insertRun('2026-09-16 08:59:59', 'ok');
        $kept = $this->insertRun('2026-09-16 09:00:01', 'ok');
        $oldRunning = $this->insertRunningRun('2026-09-01 00:00:00', ['alpha' => 'running']);

        self::assertSame(1, static::getContainer()->get(CollectionRunRetention::class)->removeExpired());

        self::assertSame([$kept, $oldRunning], $this->connection()->fetchFirstColumn('SELECT id FROM content_collection_runs ORDER BY id'));
        self::assertNotSame($old, $kept);
    }

    /**
     * @param array<string, string> $sections code => status
     */
    private function insertRunningRun(string $startedAt, array $sections): int
    {
        $id = $this->insertRun($startedAt, 'running');
        $position = 0;

        foreach ($sections as $code => $status) {
            $this->connection()->insert('content_collection_run_sections', [
                'run_id' => $id,
                'position' => ++$position,
                'code' => $code,
                'name' => $code,
                'status' => $status,
                'added' => 0,
                'skipped' => 0,
                'items' => '[]',
            ]);
        }

        return $id;
    }

    private function insertRun(string $startedAt, string $status): int
    {
        $this->connection()->insert('content_collection_runs', [
            'started_at' => $startedAt,
            'finished_at' => 'running' === $status ? null : $startedAt,
            'triggered_by' => 'schedule',
            'dry_run' => 'false',
            'status' => $status,
        ]);

        return (int) $this->connection()->lastInsertId();
    }
}
