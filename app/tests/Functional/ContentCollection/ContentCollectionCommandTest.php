<?php

declare(strict_types=1);

namespace App\Tests\Functional\ContentCollection;

use App\ContentCollection\Presentation\Scheduler\CollectContentHandler;
use App\ContentCollection\Presentation\Scheduler\CollectContentMessage;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Console commands of content collection and the message of the schedule, with the registered sections.
 * The test database has no game cs2, so the section "servers_cs2" fails before it requests the source (no network).
 */
final class ContentCollectionCommandTest extends ContentCollectionTestCase
{
    public function testScheduleMessageRunsTheRegisteredSections(): void
    {
        $this->switchOn('all', 'servers_cs2');

        (static::getContainer()->get(CollectContentHandler::class))(new CollectContentMessage());

        self::assertSame(
            [['schedule', 'failed', false]],
            $this->connection()->fetchAllNumeric('SELECT triggered_by, status, dry_run FROM content_collection_runs'),
        );
        self::assertSame(
            [
                ['servers_cs2', 'Серверы CS2', 'failed', 'catalog_not_ready', 'Game "cs2" does not exist in the catalog.'],
                ['news', 'Новости', 'disabled', 'section_disabled', null],
                ['leagues', 'Карточки лиг и сезонов', 'disabled', 'section_disabled', null],
            ],
            $this->connection()->fetchAllNumeric('SELECT code, name, status, reason_code, detail FROM content_collection_run_sections ORDER BY position'),
        );
    }

    public function testManualRunWithSectionsDryRunAndJson(): void
    {
        $this->switchOn('all', 'servers_cs2');
        $tester = $this->tester('app:content:collect');

        self::assertSame(Command::FAILURE, $tester->execute(['--section' => ['servers_cs2'], '--dry-run' => true, '--format' => 'json']));

        $run = json_decode($tester->getDisplay(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($run);
        self::assertSame(['manual', true, 'failed', 'servers_cs2'], [$run['trigger'], $run['dry_run'], $run['status'], $this->at($run, 'sections', 0, 'code')]);
        self::assertStringContainsString('"skipped_by_reason": {}', $tester->getDisplay());

        self::assertSame(Command::FAILURE, $tester->execute([]));
        self::assertStringContainsString('Run 2: failed.', $tester->getDisplay());
        self::assertStringContainsString('В каталоге нет игры или шаблона характеристик для раздела', $tester->getDisplay());

        self::assertSame(Command::INVALID, $tester->execute(['--section' => ['servers_l2']]));
        self::assertSame(Command::INVALID, $tester->execute(['--format' => 'xml']));
        self::assertSame(2, $this->connection()->fetchOne('SELECT COUNT(*) FROM content_collection_runs'));
    }

    public function testManualRunFollowsTheSwitches(): void
    {
        $this->switchOn('servers_cs2');
        $tester = $this->tester('app:content:collect');

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertSame([['skipped', 'collection_disabled']], $this->connection()->fetchAllNumeric('SELECT status, reason FROM content_collection_runs'));
    }

    public function testSwitchAndStatus(): void
    {
        $switch = $this->tester('app:content:switch');

        self::assertSame(Command::SUCCESS, $switch->execute(['target' => 'all', 'state' => 'on']));
        self::assertSame(Command::SUCCESS, $switch->execute(['target' => 'servers_cs2', 'state' => 'on']));
        self::assertSame(Command::SUCCESS, $switch->execute(['target' => 'servers_cs2', 'state' => 'off']));

        self::assertSame(
            [['all', true], ['servers_cs2', false]],
            $this->connection()->fetchAllNumeric('SELECT code, enabled FROM content_collection_switches ORDER BY code'),
        );
        self::assertSame(0, $this->connection()->fetchOne('SELECT COUNT(*) FROM admin_action_log'), 'Console changes are not admin actions.');

        self::assertSame(Command::INVALID, $switch->execute(['target' => 'servers_l2', 'state' => 'on']));
        self::assertSame(Command::INVALID, $switch->execute(['target' => 'all', 'state' => 'maybe']));

        $status = $this->tester('app:content:status');
        self::assertSame(Command::SUCCESS, $status->execute([]));
        self::assertStringContainsString('Collection: on.', $status->getDisplay());
        self::assertStringContainsString('Next run: 2026-12-15 18:00 MSK', $status->getDisplay());
        self::assertMatchesRegularExpression('/servers_cs2\s+Серверы CS2\s+off/u', $status->getDisplay());
    }

    private function tester(string $name): CommandTester
    {
        $kernel = static::$kernel;
        self::assertNotNull($kernel);

        return new CommandTester((new Application($kernel))->find($name));
    }
}
