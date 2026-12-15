<?php

declare(strict_types=1);

namespace App\Tests\Functional\ContentCollection;

use App\ContentCollection\Application\ContentCollector;
use App\ContentCollection\Application\ProcessedRecords;
use App\ContentCollection\Application\Section\SectionContext;
use App\ContentCollection\Domain\Model\CollectedItem;
use App\ContentCollection\Domain\Model\ItemOutcome;
use App\ContentCollection\Domain\Model\ItemReason;
use App\ContentCollection\Domain\Model\ProcessedRecord;
use App\ContentCollection\Domain\Model\RunTrigger;
use App\ContentCollection\Domain\Model\SectionReason;
use App\ContentCollection\Domain\Model\SectionResult;
use App\ContentCollection\Domain\Model\SectionStatus;
use App\ContentCollection\Infrastructure\Doctrine\DoctrineProcessedRecordRepository;
use App\Shared\Infrastructure\Doctrine\EntityWriter;
use App\Tests\Support\ScriptedCollectionSection;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * A section whose limit per run was reached in 3 executed runs in a row switches itself off, and only switching it on
 * brings it back (T-166, Р2, К5.2). Also the journal of handled records, which a dry run never writes (analyst, 2.2).
 */
final class SectionPauseTest extends ContentCollectionTestCase
{
    private bool $limitReached = true;

    private SectionStatus $status = SectionStatus::Ok;

    private ScriptedCollectionSection $servers;

    private ?ContentCollector $runner = null;

    private ScriptedCollectionSection $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->servers = new ScriptedCollectionSection('servers_cs2', 1, fn (): SectionResult => $this->scriptedResult());
        $this->other = new ScriptedCollectionSection('alpha', 2, static fn (): SectionResult => SectionResult::ok(0, []));
        $this->switchOn('all', 'servers_cs2', 'alpha');
    }

    public function testThirdRunInARowWithTheLimitReachedPausesTheSection(): void
    {
        $this->runner()->collect(RunTrigger::Schedule, false);
        $second = $this->runner()->collect(RunTrigger::Schedule, false);
        self::assertSame([], $second->section('servers_cs2')->warnings());

        $third = $this->runner()->collect(RunTrigger::Schedule, false);

        self::assertSame([SectionStatus::Ok, [[
            'code' => 'flood_suspected',
            'text' => '3 запуска подряд исчерпан лимит: похоже на заливку. Раздел выключен со следующего запуска, проверьте добавленное и включите',
            'detail' => null,
        ]]], [$third->section('servers_cs2')->status(), array_map(static fn ($warning): array => $warning->toArray(), $third->section('servers_cs2')->warnings())]);
        self::assertSame([false, 3, $third->id()], $this->switchRow());

        $fourth = $this->runner()->collect(RunTrigger::Schedule, false);
        $paused = $fourth->section('servers_cs2');
        self::assertSame([SectionStatus::Disabled, 'flood_suspected', '3 запуска подряд исчерпан лимит: похоже на заливку. Раздел выключен, проверьте добавленное и включите'], [
            $paused->status(), $paused->reason()?->code, $paused->reason()?->text,
        ]);
        self::assertCount(3, $this->servers->calls);

        $token = $this->administratorToken();
        $this->request('GET', '/api/v1/admin/content-collection', token: $token);
        self::assertSame([false, [
            'reason' => 'flood_suspected',
            'reason_text' => '3 запуска подряд исчерпан лимит: похоже на заливку. Раздел выключен, проверьте добавленное и включите',
            'since' => '2026-12-15T09:00:00+00:00',
            'run_id' => $third->id(),
        ]], [$this->at($this->data(), 'sections', 0, 'enabled'), $this->at($this->data(), 'sections', 0, 'paused')]);
        self::assertSame([[
            'code' => 'flood_suspected',
            'text' => '3 запуска подряд исчерпан лимит: похоже на заливку. Раздел выключен со следующего запуска, проверьте добавленное и включите',
            'detail' => null,
        ]], $this->at($this->data(), 'sections', 0, 'last_run', 'warnings'));

        $this->request('POST', '/api/v1/admin/content-collection/sections/servers_cs2/disable', token: $token);
        self::assertNotNull($this->at($this->data(), 'sections', 0, 'paused'), 'Switching off keeps the pause.');

        $this->request('POST', '/api/v1/admin/content-collection/sections/servers_cs2/enable', token: $token);
        self::assertSame([true, null], [$this->at($this->data(), 'sections', 0, 'enabled'), $this->at($this->data(), 'sections', 0, 'paused')]);
        self::assertSame([true, 0, null], $this->switchRow(), 'Switching on starts counting anew.');

        $this->runner()->collect(RunTrigger::Schedule, false);
        self::assertSame([true, 1, null], $this->switchRow());
    }

    public function testRunWithoutTheLimitReachedStartsCountingAnew(): void
    {
        $this->runner()->collect(RunTrigger::Schedule, false);
        $this->runner()->collect(RunTrigger::Schedule, false);
        $this->limitReached = false;
        $this->runner()->collect(RunTrigger::Schedule, false);
        self::assertSame([true, 0, null], $this->switchRow());

        $this->status = SectionStatus::Failed;
        $this->limitReached = true;
        $this->runner()->collect(RunTrigger::Schedule, false);
        self::assertSame([true, 1, null], $this->switchRow(), 'A failed run that kept what it wrote counts too.');
    }

    public function testDryAndSkippedRunsAreNotCounted(): void
    {
        $this->runner()->collect(RunTrigger::Schedule, false);
        $this->runner()->collect(RunTrigger::Manual, true);
        $this->runner()->collect(RunTrigger::Manual, true);
        $this->status = SectionStatus::Skipped;
        $this->runner()->collect(RunTrigger::Schedule, false);
        self::assertSame([true, 1, null], $this->switchRow());

        $this->status = SectionStatus::Ok;
        $this->runner()->collect(RunTrigger::Schedule, false);
        $this->runner()->collect(RunTrigger::Schedule, false);
        self::assertSame([false, 3, 6], $this->switchRow());
    }

    public function testCommandSwitchingOnLiftsThePause(): void
    {
        for ($run = 1; $run <= 3; ++$run) {
            $this->runner()->collect(RunTrigger::Schedule, false);
        }

        $tester = new CommandTester((new Application($this->client->getKernel()))->find('app:content:status'));
        $tester->execute([]);
        self::assertMatchesRegularExpression('/servers_cs2\s+Серверы CS2\s+off, paused since 2026-12-15 12:00/u', $tester->getDisplay());

        $switch = new CommandTester((new Application($this->client->getKernel()))->find('app:content:switch'));
        $switch->execute(['target' => 'servers_cs2', 'state' => 'on']);
        self::assertSame([true, 0, null], $this->switchRow());
    }

    public function testJournalOfHandledRecordsIsNotWrittenByADryRun(): void
    {
        // Built here: until the sections use it (П4, П5), the container drops the unused service.
        $container = static::getContainer();
        $journal = new ProcessedRecords(new DoctrineProcessedRecordRepository($container->get('doctrine.orm.entity_manager'), $container->get(EntityWriter::class)), $this->clock);
        $url = 'https://store.steampowered.com/news/app/730/view/11';
        $context = new SectionContext(false, $this->clock->now()->modify('+10 minutes'), 1);

        $journal->write($context, 'news', $url, 'cs2', static function (ProcessedRecord $record, \DateTimeImmutable $now): void {
            $record->countAttempt($now);
            $record->settle(ItemOutcome::Skipped, 'ai_invalid_answer', false, null, $now);
        });
        $journal->write($context, 'news', $url, 'cs2', static function (ProcessedRecord $record, \DateTimeImmutable $now): void {
            $record->countAttempt($now);
            $record->settle(ItemOutcome::Added, null, true, 131, $now);
            $record->keep(['league' => null], $now);
        });

        $stored = $journal->of('news', [$url, 'https://t.me/Lineage2Russia/1'])[$url] ?? null;
        self::assertInstanceOf(ProcessedRecord::class, $stored);
        self::assertSame([ItemOutcome::Added, true, 2, 131, ['league' => null], 'cs2'], [$stored->outcome(), $stored->isFinal(), $stored->attempts(), $stored->entityId(), $stored->data(), $stored->game()]);
        self::assertSame([], $journal->of('leagues', [$url]), 'Every section has its own journal.');

        $this->expectException(\LogicException::class);
        $journal->write(new SectionContext(true, $this->clock->now(), 2), 'news', $url, 'cs2', static function (): void {
        });
    }

    /**
     * Built on first use: the clock of the test is frozen after setUp().
     */
    private function runner(): ContentCollector
    {
        return $this->runner ??= $this->collector([$this->servers, $this->other]);
    }

    private function scriptedResult(): SectionResult
    {
        $items = [$this->limitReached
            ? CollectedItem::skipped(ItemReason::limit(5), 'Server 6', null, null)
            : CollectedItem::skipped(new ItemReason('new_mode_limit', 'Лимит новых вариантов'), 'Server 6', null, null)];

        return match ($this->status) {
            SectionStatus::Failed => SectionResult::failed(SectionReason::sourceHttpError(), null, 6, $items),
            SectionStatus::Skipped => SectionResult::skipped(new SectionReason('group_inactive', 'Группа выключена')),
            default => SectionResult::ok(6, $items),
        };
    }

    /**
     * @return array{bool, int, int|null} enabled, runs in a row with the limit reached, run that paused the section
     */
    private function switchRow(): array
    {
        $row = $this->connection()->fetchAssociative("SELECT enabled, limit_streak, paused_run_id FROM content_collection_switches WHERE code = 'servers_cs2'");
        self::assertIsArray($row);

        self::assertIsBool($row['enabled']);
        self::assertIsInt($row['limit_streak']);
        self::assertTrue(null === $row['paused_run_id'] || \is_int($row['paused_run_id']));

        return [$row['enabled'], $row['limit_streak'], $row['paused_run_id']];
    }
}
