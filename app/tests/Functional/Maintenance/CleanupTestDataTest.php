<?php

declare(strict_types=1);

namespace App\Tests\Functional\Maintenance;

use App\Maintenance\Application\Backup;
use App\Maintenance\Application\CleanupCriteria;
use App\Maintenance\Application\TestDataCleanup;
use App\Maintenance\Infrastructure\DbalTestDataStore;
use App\Maintenance\Infrastructure\LocalBackup;
use App\Media\Infrastructure\Storage\LocalFileStorage;
use App\Shared\Domain\Exception\DomainRuleViolation;
use App\Shared\Infrastructure\Cache\SymfonyTagAwareCache;
use App\Tests\Functional\ApiTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;

final class CleanupTestDataTest extends ApiTestCase
{
    private const string OLD = '2026-12-10 12:00:00';

    private const string NEW = '2026-12-11 09:00:00';

    private const string BEFORE = '2026-12-11T00:00:00+03:00';

    private Filesystem $filesystem;

    private string $mediaDirectory;

    private string $backupDirectory;

    /** @var array<string, int> */
    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->filesystem = new Filesystem();
        $this->mediaDirectory = $this->stringParameter('app.media_directory');
        $this->backupDirectory = $this->stringParameter('app.cleanup_backup_directory');
        $this->filesystem->remove([$this->mediaDirectory, $this->backupDirectory]);

        $this->seed();
    }

    public function testPreviewListsTestDataAndChangesNothing(): void
    {
        $before = $this->counts();

        $report = $this->cleanup()->preview($this->criteria());

        self::assertSame($before, $this->counts());
        self::assertSame(['#'.$this->ids['qaGame'].' qa-x'], $report->games);
        self::assertSame(['#'.$this->ids['serverOld'].' Demo Old (lineage-2)', '#'.$this->ids['serverQa'].' QA Server (qa-x)'], $report->servers);
        self::assertSame(['#'.$this->ids['groupQa'].' qa_group (qa-x)'], $report->serverGroups);
        self::assertSame(1, $report->attributeTemplates);
        self::assertSame(1, $report->seoEntries);
        self::assertSame(['#'.$this->ids['newsOld'].' Old news'], $report->news);
        self::assertSame(['#'.$this->ids['blockPromo'].' promo', '#'.$this->ids['blockLookalike'].' seoxgamexfoo'], $report->contentBlocks);
        self::assertSame(1, $report->users);
        self::assertSame(1, $report->placements);
        self::assertSame(2, $report->serverLikes);
        self::assertSame(1, $report->newsLikes);
        self::assertFileExists($this->mediaDirectory.'/old-unused.png');
        self::assertDirectoryDoesNotExist($this->backupDirectory);
    }

    public function testDeletesTestDataAndKeepsEverythingElse(): void
    {
        $result = $this->cleanup()->run($this->criteria());

        self::assertSame(0, $this->rowCount('servers', 'id = '.$this->ids['serverOld']));
        self::assertSame(1, $this->rowCount('server_groups', 'id = '.$this->ids['groupOld']), 'groups of real games are catalog structure');
        self::assertSame(0, $this->rowCount('server_groups', 'id = '.$this->ids['groupQa']));
        self::assertSame(0, $this->rowCount('games', 'id = '.$this->ids['qaGame']));
        self::assertSame(0, $this->rowCount('attribute_templates'));
        self::assertSame(0, $this->rowCount('seo_entries'));
        self::assertSame(0, $this->rowCount('servers', 'id = '.$this->ids['serverQa']));
        self::assertSame(0, $this->rowCount('news', 'id = '.$this->ids['newsOld']));
        self::assertSame(0, $this->rowCount('users', 'id = '.$this->ids['userOld']));
        self::assertSame(0, $this->rowCount('user_access_tokens'));
        self::assertSame(0, $this->rowCount('cms_content_blocks', 'id IN ('.$this->ids['blockPromo'].', '.$this->ids['blockLookalike'].')'));
        self::assertSame(0, $this->rowCount('placements', 'server_id = '.$this->ids['serverOld']));

        self::assertSame(1, $this->rowCount('servers', 'id = '.$this->ids['serverPoe']), 'PoE server stays even though it is old');
        self::assertSame(1, $this->rowCount('server_groups', 'id = '.$this->ids['groupPoe']));
        self::assertSame(1, $this->rowCount('placements', 'server_id = '.$this->ids['serverPoe']));
        self::assertSame(1, $this->rowCount('servers', 'id = '.$this->ids['serverNew']));
        self::assertSame(1, $this->rowCount('servers', 'id = '.$this->ids['serverBoundary']), 'a record created exactly at the cutoff is not older than it');
        self::assertSame(1, $this->rowCount('news', 'id = '.$this->ids['newsNew']));
        self::assertSame(1, $this->rowCount('users', 'id = '.$this->ids['userNew']));
        self::assertSame(3, $this->rowCount('games'), 'real games and a test game created after the cutoff stay');
        self::assertSame(1, $this->rowCount('admin_users'));
        self::assertSame(3, $this->rowCount('cms_content_blocks'));

        self::assertSame(1, $this->number($this->connection()->fetchOne('SELECT likes_count FROM servers WHERE id = ?', [$this->ids['serverPoe']])));

        self::assertSame(2, $this->rowCount('media_files'), 'a file used by a kept record and a new unused file stay');
        self::assertFileDoesNotExist($this->mediaDirectory.'/old-unused.png');
        self::assertFileDoesNotExist($this->mediaDirectory.'/old-news.png');
        self::assertFileExists($this->mediaDirectory.'/old-block.png');
        self::assertFileExists($this->mediaDirectory.'/new-unused.png');

        self::assertFileExists($result->backupPath.'/database.sql');
        self::assertFileExists($result->backupPath.'/uploads/old-unused.png');
        self::assertFileExists($result->backupPath.'/uploads/old-news.png');
        self::assertFileDoesNotExist($result->backupPath.'/uploads/old-block.png');
    }

    public function testRepeatedRunDeletesNothing(): void
    {
        $this->cleanup()->run($this->criteria());
        $afterFirst = $this->counts();

        $second = $this->cleanup()->run($this->criteria());

        self::assertSame($afterFirst, $this->counts());
        self::assertSame([], $second->report->servers);
        self::assertSame([], $second->report->news);
        self::assertSame([], $second->report->mediaPaths);
        self::assertSame(0, $second->report->users);
    }

    public function testBackupRestoresDeletedData(): void
    {
        $before = $this->counts();
        $backupPath = $this->cleanup()->run($this->criteria())->backupPath;
        self::assertNotSame($before, $this->counts());

        $connection = $this->connection();
        $tables = $connection->fetchOne("SELECT string_agg(quote_ident(tablename), ', ') FROM pg_tables WHERE schemaname = 'public'");
        self::assertIsString($tables);
        $connection->executeStatement(\sprintf('TRUNCATE %s RESTART IDENTITY CASCADE', $tables));
        $connection->executeStatement((string) file_get_contents($backupPath.'/database.sql'));

        self::assertSame($before, $this->counts());
        $nextId = $this->number($connection->fetchOne('INSERT INTO media_files (path, mime_type, size, width, height, created_at) VALUES (\'x.png\', \'image/png\', 1, 1, 1, now()) RETURNING id'));
        self::assertSame($this->ids['mediaNewUnused'] + 1, $nextId, 'sequences continue after the restored ids');
    }

    public function testNothingIsDeletedWithoutBackup(): void
    {
        $before = $this->counts();
        $failingBackup = new class implements Backup {
            public function create(array $mediaPaths): string
            {
                throw new \RuntimeException('disk is full');
            }
        };

        try {
            $this->cleanup($failingBackup)->run($this->criteria());
            self::fail('Cleanup must fail when the backup fails.');
        } catch (\RuntimeException) {
        }

        self::assertSame($before, $this->counts());
        self::assertFileExists($this->mediaDirectory.'/old-unused.png');
    }

    public function testUnknownKeptGameDeletesNothing(): void
    {
        $before = $this->counts();

        try {
            $this->cleanup()->run(new CleanupCriteria(new \DateTimeImmutable(self::BEFORE), ['poe-typo']));
            self::fail('A missing kept game must stop the cleanup.');
        } catch (DomainRuleViolation $exception) {
            self::assertSame('kept_game_not_found', $exception->errorCode);
        }

        self::assertSame($before, $this->counts());
        self::assertDirectoryDoesNotExist($this->backupDirectory);
    }

    public function testKeepsEveryGameWhenAllGamesAreKept(): void
    {
        $report = $this->cleanup()->preview(new CleanupCriteria(new \DateTimeImmutable(self::BEFORE), ['poe2', 'lineage-2', 'qa-x']));

        self::assertSame([], $report->games);

        self::assertSame([], $report->servers);
        self::assertSame([], $report->serverGroups);
        self::assertCount(1, $report->news, 'news are not tied to a game');
    }

    public function testMediaReferencesCoverEveryForeignKeyToMediaFiles(): void
    {
        $rows = $this->connection()->fetchAllAssociative(
            "SELECT c.conrelid::regclass::text AS table_name, a.attname AS column_name
             FROM pg_constraint c JOIN pg_attribute a ON a.attrelid = c.conrelid AND a.attnum = ANY (c.conkey)
             WHERE c.contype = 'f' AND c.confrelid = 'media_files'::regclass",
        );
        $actual = [];

        foreach ($rows as $row) {
            self::assertIsString($row['table_name']);
            self::assertIsString($row['column_name']);
            $actual[$row['table_name']] = $row['column_name'];
        }

        ksort($actual);
        $expected = DbalTestDataStore::MEDIA_REFERENCES;
        ksort($expected);

        self::assertSame($expected, $actual);
    }

    public function testCommandShowsListByDefaultAndDeletesWithExecute(): void
    {
        $tester = $this->commandTester();

        $tester->execute(['--before' => self::BEFORE]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('Demo Old (lineage-2)', $tester->getDisplay());
        self::assertStringContainsString('Dry run', $tester->getDisplay());
        self::assertSame(1, $this->rowCount('servers', 'id = '.$this->ids['serverOld']));

        $tester->execute(['--before' => self::BEFORE, '--execute' => true]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('Deleted. Backup:', $tester->getDisplay());
        self::assertCount(1, glob($this->backupDirectory.'/*/database.sql') ?: []);
        self::assertSame(0, $this->rowCount('servers', 'id = '.$this->ids['serverOld']));
        self::assertSame(1, $this->rowCount('servers', 'id = '.$this->ids['serverPoe']));
    }

    public function testCommandAcceptsRunMomentAsCutoff(): void
    {
        $tester = $this->commandTester();

        $tester->execute(['--before' => '2026-12-11T09:00:01+00:00', '--execute' => true]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertSame(0, $this->rowCount('users'), 'visitors created before the run moment are deleted');
        self::assertSame(0, $this->rowCount('servers', 'id = '.$this->ids['serverNew']));
        self::assertSame(1, $this->rowCount('servers', 'id = '.$this->ids['serverPoe']));
        self::assertSame(1, $this->rowCount('server_groups', 'id = '.$this->ids['groupOld']));

        $tester->execute(['--before' => '2026-12-11T09:00:01+00:00', '--execute' => true]);
        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
    }

    public function testCommandRejectsInvalidDateAndUnknownGame(): void
    {
        $tester = $this->commandTester();

        $tester->execute(['--before' => 'not a date']);
        self::assertSame(Command::INVALID, $tester->getStatusCode());

        $tester->execute(['--before' => self::BEFORE, '--keep-game' => ['poe-typo'], '--execute' => true]);
        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertSame(1, $this->rowCount('servers', 'id = '.$this->ids['serverOld']));
    }

    private function commandTester(): CommandTester
    {
        return new CommandTester((new Application($this->client->getKernel()))->find('app:cleanup:test-data'));
    }

    private function criteria(): CleanupCriteria
    {
        return new CleanupCriteria(new \DateTimeImmutable(self::BEFORE), ['poe2']);
    }

    private function cleanup(?Backup $backup = null): TestDataCleanup
    {
        $connection = $this->connection();

        return new TestDataCleanup(
            new DbalTestDataStore($connection),
            $backup ?? new LocalBackup($connection, $this->filesystem, new NativeClock(), $this->backupDirectory, $this->mediaDirectory),
            new LocalFileStorage($this->filesystem, $this->mediaDirectory, 'http://localhost/uploads'),
            new SymfonyTagAwareCache(static::getContainer()->get('app.tagged_cache')),
        );
    }

    private function seed(): void
    {
        $name = '{"ru": "x"}';

        $mediaOldUnused = $this->media('old-unused.png', self::OLD);
        $mediaOldNews = $this->media('old-news.png', self::OLD);
        $mediaOldBlock = $this->media('old-block.png', self::OLD);
        $this->ids['mediaNewUnused'] = $this->media('new-unused.png', self::NEW);
        self::assertGreaterThan($mediaOldUnused, $mediaOldNews);

        $lineage = $this->insert('games', ['slug' => 'lineage-2', 'name' => $name, 'position' => 1, 'is_active' => 'true', 'created_at' => self::OLD, 'updated_at' => self::OLD]);
        $poe = $this->insert('games', ['slug' => 'poe2', 'name' => $name, 'position' => 2, 'is_active' => 'true', 'created_at' => self::OLD, 'updated_at' => self::OLD]);
        $this->insert('admin_users', ['email' => 'root@example.com', 'password_hash' => 'x', 'role' => 'administrator', 'created_at' => self::OLD, 'updated_at' => self::OLD]);

        $this->ids['serverOld'] = $this->server($lineage, 'Demo Old', self::OLD, 1);
        $this->ids['serverPoe'] = $this->server($poe, 'PoE Old', self::OLD, 2);
        $this->ids['serverNew'] = $this->server($lineage, 'Real New', self::NEW);
        $this->ids['serverBoundary'] = $this->server($lineage, 'Boundary', '2026-12-10 21:00:00');

        $this->ids['groupOld'] = $this->group($lineage, 'opened', self::OLD);
        $this->ids['groupPoe'] = $this->group($poe, 'poe2_new_league', self::OLD);
        $this->group($lineage, 'fresh', self::NEW);

        $this->ids['qaGame'] = $this->insert('games', ['slug' => 'qa-x', 'name' => $name, 'position' => 3, 'is_active' => 'true', 'created_at' => self::OLD, 'updated_at' => self::OLD]);
        $this->insert('games', ['slug' => 'qa-fresh', 'name' => $name, 'position' => 4, 'is_active' => 'true', 'created_at' => self::NEW, 'updated_at' => self::NEW]);
        $this->ids['groupQa'] = $this->group($this->ids['qaGame'], 'qa_group', self::OLD);
        $this->ids['serverQa'] = $this->server($this->ids['qaGame'], 'QA Server', self::NEW);
        $this->insert('attribute_templates', ['game_id' => $this->ids['qaGame'], 'name' => 'qa', 'fields' => '[]', 'created_at' => self::OLD, 'updated_at' => self::OLD]);
        $this->insert('seo_entries', ['game_id' => $this->ids['qaGame'], 'page_key' => 'game:qa', 'page_type' => 'game', 'updated_at' => self::OLD]);

        $this->placement($this->ids['serverOld'], $this->ids['groupOld']);
        $this->placement($this->ids['serverPoe'], $this->ids['groupPoe']);

        $this->ids['newsOld'] = $this->news('Old news', self::OLD, $mediaOldNews);
        $this->ids['newsNew'] = $this->news('New news', self::NEW, null);

        $this->block('seo_home', self::OLD, $mediaOldBlock);
        $this->block('seo_game_lineage-2', self::OLD, null);
        $this->ids['blockPromo'] = $this->block('promo', self::OLD, null);
        $this->ids['blockLookalike'] = $this->block('seoxgamexfoo', self::OLD, null);
        $this->block('promo_new', self::NEW, null);

        $this->ids['userOld'] = $this->user('old@example.test', self::OLD);
        $this->ids['userNew'] = $this->user('new@example.test', self::NEW);

        $this->connection()->executeStatement(
            "INSERT INTO user_access_tokens (token_hash, expires_at, created_at, user_id) VALUES ('h', '2027-01-01 00:00:00', ?, ?)",
            [self::OLD, $this->ids['userOld']],
        );

        $this->like('server_likes', 'server_id', $this->ids['serverPoe'], $this->ids['userOld']);
        $this->like('server_likes', 'server_id', $this->ids['serverPoe'], $this->ids['userNew']);
        $this->like('server_likes', 'server_id', $this->ids['serverOld'], $this->ids['userNew']);
        $this->like('news_likes', 'news_id', $this->ids['newsOld'], $this->ids['userNew']);
        $this->connection()->executeStatement('UPDATE servers SET likes_count = 2 WHERE id = ?', [$this->ids['serverPoe']]);
    }

    /**
     * @param array<string, scalar> $data
     */
    private function insert(string $table, array $data): int
    {
        $columns = implode(', ', array_keys($data));
        $placeholders = implode(', ', array_fill(0, \count($data), '?'));

        return $this->number($this->connection()->fetchOne(
            \sprintf('INSERT INTO %s (%s) VALUES (%s) RETURNING id', $table, $columns, $placeholders),
            array_values($data),
        ));
    }

    private function media(string $path, string $createdAt): int
    {
        $this->filesystem->dumpFile($this->mediaDirectory.'/'.$path, 'image');

        return $this->insert('media_files', ['path' => $path, 'mime_type' => 'image/png', 'size' => 5, 'width' => 1, 'height' => 1, 'created_at' => $createdAt]);
    }

    private function server(int $gameId, string $name, string $createdAt, int $likes = 0): int
    {
        return $this->insert('servers', [
            'game_id' => $gameId, 'name' => $name, 'url' => 'https://example.com', 'likes_count' => $likes, 'online' => 0,
            'attribute_values' => '{}', 'custom_attributes' => '[]', 'is_active' => 'true', 'created_at' => $createdAt, 'updated_at' => $createdAt,
        ]);
    }

    private function group(int $gameId, string $code, string $createdAt): int
    {
        return $this->insert('server_groups', [
            'game_id' => $gameId, 'code' => $code, 'title' => '{"ru": "x"}', 'position' => 1, 'is_active' => 'true',
            'sort_mode' => 'created_at', 'display_mode' => 'list', 'created_at' => $createdAt, 'updated_at' => $createdAt,
        ]);
    }

    private function placement(int $serverId, int $groupId): int
    {
        return $this->insert('placements', [
            'server_id' => $serverId, 'group_id' => $groupId, 'status' => 'active', 'type' => 'standard',
            'starts_at' => self::OLD, 'expires_at' => '2027-01-01 00:00:00', 'created_at' => self::OLD, 'updated_at' => self::OLD,
        ]);
    }

    private function news(string $title, string $createdAt, ?int $imageId): int
    {
        $data = [
            'status' => 'draft', 'likes_count' => 0, 'title' => json_encode(['ru' => $title], \JSON_THROW_ON_ERROR),
            'content' => '{"ru": "x"}', 'created_at' => $createdAt, 'updated_at' => $createdAt,
        ];

        if (null !== $imageId) {
            $data['image_id'] = $imageId;
        }

        return $this->insert('news', $data);
    }

    private function block(string $code, string $createdAt, ?int $imageId): int
    {
        $data = ['code' => $code, 'position' => 1, 'is_active' => 'true', 'created_at' => $createdAt, 'updated_at' => $createdAt];

        if (null !== $imageId) {
            $data['image_id'] = $imageId;
        }

        return $this->insert('cms_content_blocks', $data);
    }

    private function user(string $email, string $createdAt): int
    {
        return $this->insert('users', ['email' => $email, 'password_hash' => 'x', 'is_blocked' => 'false', 'created_at' => $createdAt, 'updated_at' => $createdAt]);
    }

    private function like(string $table, string $column, int $targetId, int $userId): void
    {
        $this->insert($table, [$column => $targetId, 'user_id' => $userId, 'created_at' => self::OLD]);
    }

    private function stringParameter(string $name): string
    {
        $value = static::getContainer()->getParameter($name);
        self::assertIsString($value);

        return $value;
    }

    private function number(mixed $value): int
    {
        self::assertIsNumeric($value);

        return (int) $value;
    }

    private function rowCount(string $table, string $where = 'TRUE'): int
    {
        return $this->number($this->connection()->fetchOne(\sprintf('SELECT COUNT(*) FROM %s WHERE %s', $table, $where)));
    }

    /**
     * @return array<string, int>
     */
    private function counts(): array
    {
        $counts = [];

        foreach (['games', 'servers', 'server_groups', 'placements', 'news', 'cms_content_blocks', 'media_files', 'users', 'user_access_tokens', 'server_likes', 'news_likes', 'admin_users'] as $table) {
            $counts[$table] = $this->rowCount($table);
        }

        return $counts;
    }
}
