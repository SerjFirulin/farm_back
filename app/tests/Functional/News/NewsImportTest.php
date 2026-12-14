<?php

declare(strict_types=1);

namespace App\Tests\Functional\News;

use App\News\Application\NewsSourceUrl;
use App\Tests\Functional\Catalog\CatalogAdminTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class NewsImportTest extends CatalogAdminTestCase
{
    /** @var list<string> */
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }

        parent::tearDown();
    }

    public function testCreatesPublishedNewsAndRepeatedRunChangesNothing(): void
    {
        $game = $this->createGame('poe2');
        $file = $this->file([
            $this->record('poe-league', ['game' => 'poe2', 'published_at' => '2026-03-06', 'source_url' => 'https://example.com/poe']),
            $this->record('other-news', ['published_at' => '2026-02-01T10:30:00+03:00']),
        ]);

        $this->request('GET', '/api/v1/news');
        self::assertCount(0, $this->data(), 'The empty list is cached before the import.');

        $tester = $this->runImport($file);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('Created: 2, updated: 0, skipped: 0', $tester->getDisplay());

        $this->request('GET', '/api/v1/news', headers: ['Accept-Language' => 'en']);
        self::assertSame(['Title en poe-league', 'Title en other-news'], array_column($this->data(), 'title'));
        self::assertSame('2026-03-06T12:00:00+00:00', $this->first()['published_at']);
        self::assertSame('2026-03-06T12:00:00+00:00', $this->first()['modified_at']);
        self::assertSame($game, $this->gameOf($this->first())['id']);
        self::assertSame('2026-02-01T07:30:00+00:00', $this->secondItem()['published_at']);

        $this->request('GET', '/api/v1/news/'.$this->intAt($this->first(), 'id'), headers: ['Accept-Language' => 'ru']);
        self::assertSame('Заголовок ru poe-league', $this->data()['title']);
        self::assertSame('https://example.com/poe', $this->data()['source_url']);
        self::assertArrayNotHasKey('import_key', $this->data());

        $this->admin('GET', '/api/v1/admin/news');
        self::assertSame(['published', 'published'], array_column($this->data(), 'status'));
        self::assertSame([0, 0], array_column($this->data(), 'likes_count'));

        $before = $this->snapshot();
        $this->connection()->executeStatement("UPDATE news SET updated_at = '2026-06-01 00:00:00'");
        $before = $this->snapshot();

        $again = $this->runImport($file);
        self::assertSame(Command::SUCCESS, $again->getStatusCode());
        self::assertStringContainsString('Created: 0, updated: 0, skipped: 2', $again->getDisplay());
        self::assertSame($before, $this->snapshot());

        $unchanged = $this->runImport($file, ['--update' => true]);
        self::assertSame(Command::SUCCESS, $unchanged->getStatusCode());
        self::assertStringContainsString('Created: 0, updated: 0, skipped: 2', $unchanged->getDisplay());
        self::assertSame($before, $this->snapshot(), '--update with the same data changes neither modified_at nor the sitemap date.');
    }

    /**
     * T-141: the column has no time zone, so both ways must store the same moment in UTC.
     */
    public function testAdministrationAndImportStoreTheSameMomentOfDateWithOffset(): void
    {
        $this->admin('POST', '/api/v1/admin/news', ['title' => ['ru' => 'Админка', 'en' => 'Admin'], 'content' => ['ru' => 'Текст'], 'status' => 'published', 'published_at' => '2026-02-01T10:00:00+03:00']);
        self::assertResponseStatusCodeSame(201);
        self::assertSame('2026-02-01T07:00:00+00:00', $this->data()['published_at']);
        $manual = $this->intAt($this->data(), 'id');

        $tester = $this->runImport($this->file([$this->record('imported', ['published_at' => '2026-02-01T10:00:00+03:00'])]));
        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
        $imported = $this->connection()->fetchOne('SELECT id FROM news WHERE import_key = ?', ['imported']);
        self::assertIsInt($imported);

        self::assertSame(['2026-02-01 07:00:00', '2026-02-01 07:00:00'], $this->storedPublishedAt([$manual, $imported]));

        foreach ([$manual, $imported] as $id) {
            $this->admin('GET', '/api/v1/admin/news/'.$id);
            self::assertSame('2026-02-01T07:00:00+00:00', $this->data()['published_at']);
            $this->request('GET', '/api/v1/news/'.$id);
            self::assertSame('2026-02-01T07:00:00+00:00', $this->data()['published_at']);
        }

        $this->admin('PUT', '/api/v1/admin/news/'.$manual, ['title' => ['ru' => 'Админка', 'en' => 'Admin'], 'content' => ['ru' => 'Текст'], 'status' => 'published', 'published_at' => '2026-02-02T10:00:00+03:00']);
        self::assertResponseIsSuccessful();
        self::assertSame('2026-02-02T07:00:00+00:00', $this->data()['published_at']);
        self::assertSame(['2026-02-02 07:00:00'], $this->storedPublishedAt([$manual]));
        $this->admin('GET', '/api/v1/admin/news/'.$manual);
        self::assertSame('2026-02-02T07:00:00+00:00', $this->data()['published_at']);

        $this->admin('PUT', '/api/v1/admin/news/'.$manual, ['title' => ['ru' => 'Админка', 'en' => 'Admin'], 'content' => ['ru' => 'Текст'], 'status' => 'draft', 'published_at' => '2026-02-03T01:00:00+03:00']);
        self::assertResponseIsSuccessful();
        self::assertSame(['2026-02-02 22:00:00'], $this->storedPublishedAt([$manual]), 'A draft keeps the moment too, even across midnight.');
    }

    public function testDryRunWritesNothing(): void
    {
        $this->createGame('poe2');
        $file = $this->file([$this->record('a', ['game' => 'poe2']), $this->record('b')]);

        $tester = $this->runImport($file, ['--dry-run' => true]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('Created: 2, updated: 0, skipped: 0', $tester->getDisplay());
        self::assertStringContainsString('Dry run: nothing was written', $tester->getDisplay());
        self::assertSame(0, $this->newsCount());

        $this->runImport($file);
        $this->connection()->executeStatement("UPDATE news SET updated_at = '2026-06-01 00:00:00'");
        $before = $this->snapshot();
        $changed = $this->file([$this->record('a', ['title' => ['ru' => 'Новый', 'en' => 'New']]), $this->record('b'), $this->record('c')]);

        $tester = $this->runImport($changed, ['--dry-run' => true, '--update' => true]);

        self::assertStringContainsString('Created: 1, updated: 1, skipped: 1', $tester->getDisplay());
        self::assertSame($before, $this->snapshot());
        self::assertSame(2, $this->newsCount());

        $invalid = $this->runImport($this->file([$this->record('a', ['game' => 'nope'])]), ['--dry-run' => true]);
        self::assertSame(Command::FAILURE, $invalid->getStatusCode(), 'A dry run reports errors too.');
    }

    public function testUpdateOverwritesLoadedDataButKeepsLikesAndStatus(): void
    {
        $poe = $this->createGame('poe2');
        $this->runImport($this->file([$this->record('a', ['game' => 'poe2', 'source_url' => 'https://example.com/old'])]));
        $this->connection()->executeStatement("UPDATE news SET likes_count = 5, status = 'draft', content_changed_at = '2026-06-01 00:00:00'");
        $id = $this->connection()->fetchOne('SELECT id FROM news');
        self::assertIsInt($id);

        $file = $this->file([$this->record('a', [
            'published_at' => '2026-01-02',
            'source_url' => 'https://example.com/new',
            'title' => ['ru' => 'Новое', 'en' => 'Changed'],
            'meta_title' => ['ru' => 'Мета', 'en' => 'Meta'],
        ])]);

        $skipped = $this->runImport($file);
        self::assertStringContainsString('Created: 0, updated: 0, skipped: 1', $skipped->getDisplay(), 'Without --update edits of the file are not applied.');

        $tester = $this->runImport($file, ['--update' => true]);

        self::assertStringContainsString('Created: 0, updated: 1, skipped: 0', $tester->getDisplay());
        $this->admin('GET', '/api/v1/admin/news/'.$id);
        self::assertSame(['ru' => 'Новое', 'en' => 'Changed'], $this->data()['title']);
        self::assertSame(['ru' => 'Мета', 'en' => 'Meta'], $this->data()['meta_title']);
        self::assertSame('2026-01-02T12:00:00+00:00', $this->data()['published_at']);
        self::assertSame('https://example.com/new', $this->data()['source_url']);
        self::assertNull($this->data()['game_id'], 'The game is taken from the file.');
        self::assertSame(5, $this->data()['likes_count']);
        self::assertSame('draft', $this->data()['status']);
        self::assertNotSame($poe, $this->data()['game_id']);
        self::assertGreaterThan('2026-06-01 00:00:00', $this->connection()->fetchOne('SELECT content_changed_at FROM news'));
    }

    public function testNewsCreatedInOtherWaysIsNeverTouched(): void
    {
        $this->admin('POST', '/api/v1/admin/news', ['title' => ['ru' => 'Заголовок ru same', 'en' => 'Title en same'], 'content' => ['ru' => 'Текст'], 'status' => 'published']);
        self::assertResponseStatusCodeSame(201);
        $manual = $this->intAt($this->data(), 'id');
        $this->admin('GET', '/api/v1/admin/news/'.$manual);
        $stored = $this->data();

        $file = $this->file([$this->record('same')]);
        $this->runImport($file);
        $this->runImport($file, ['--update' => true]);
        $this->runImport($this->file([$this->record('other')]), ['--update' => true]);

        $this->admin('GET', '/api/v1/admin/news/'.$manual);
        self::assertSame($stored, $this->data());
        self::assertSame(3, $this->newsCount(), 'The news of the file that is not in the next file is not deleted.');
    }

    public function testErrorInOneRecordWritesNothing(): void
    {
        $this->createGame('poe2');
        $broken = $this->record('broken', ['title' => ['ru' => 'Только русский']]);
        $file = $this->file([$this->record('good'), $broken, $this->record('good-two', ['game' => 'poe2'])]);

        $tester = $this->runImport($file);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('Nothing was written', $tester->getDisplay());
        self::assertStringContainsString('Record 2 (broken)', $tester->getDisplay());
        self::assertStringContainsString('title.en is required', $tester->getDisplay());
        self::assertSame(0, $this->newsCount());
    }

    public function testUnknownGameSlugIsAnErrorAndWritesNothing(): void
    {
        $this->createGame('poe2');
        $file = $this->file([$this->record('good', ['game' => 'poe2']), $this->record('typo', ['game' => 'poe-2'])]);

        $tester = $this->runImport($file);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('Game "poe-2" is not in the catalog', $tester->getDisplay());
        self::assertSame(0, $this->newsCount());
    }

    public function testUnknownGameErrorNamesRecordNumberKeyAndSlug(): void
    {
        $this->createGame('poe2');
        $file = $this->file([$this->record('good', ['game' => 'poe2']), $this->record('typo', ['game' => 'poe-2'])]);

        $tester = $this->runImport($file);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('Record 2 (typo): Game "poe-2" is not in the catalog.', $tester->getDisplay());
        self::assertStringNotContainsString('Record 1', $tester->getDisplay());
    }

    /**
     * @param array<string, mixed> $override
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalidRecords')]
    public function testInvalidRecordIsRejected(array $override, string $message): void
    {
        $file = $this->file([$this->record('good'), [...$this->record('bad'), ...$override]]);

        $tester = $this->runImport($file);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString($message, $tester->getDisplay());
        self::assertSame(0, $this->newsCount());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidRecords(): iterable
    {
        yield 'bad key' => [['key' => 'Bad Key'], 'key is required'];
        yield 'key with trailing newline' => [['key' => "bad-key\n"], 'key is required'];
        yield 'duplicate key' => [['key' => 'good'], 'already used by record 1'];
        yield 'date with trailing newline' => [['published_at' => "2026-03-06\n"], 'published_at is required'];
        yield 'no date' => [['published_at' => null], 'published_at is required'];
        yield 'bad date' => [['published_at' => '06.03.2026'], 'published_at is required'];
        yield 'future date' => [['published_at' => '2999-01-01'], 'must not be in the future'];
        yield 'nonexistent day' => [['published_at' => '2026-02-30'], 'published_at is required'];
        yield 'nonexistent day with offset' => [['published_at' => '2026-02-31T10:00:00+00:00'], 'published_at is required'];

        foreach (['+03:60', '+25:00', '+99:59', '+03:00:60', '+03:00:00', '-24:00', '+0360'] as $offset) {
            yield 'offset '.$offset => [['published_at' => '2026-12-01T10:00:00'.$offset], 'Record 2 (bad): published_at is required: ISO 8601 with a time zone or YYYY-MM-DD.'];
        }
        yield 'no title' => [['title' => null], 'title.ru and title.en are required'];
        yield 'no english content' => [['content' => ['ru' => 'Текст']], 'content.en is required'];
        yield 'empty russian title' => [['title' => ['ru' => ' ', 'en' => 'Title']], 'title.ru is required'];
        yield 'long meta title' => [['meta_title' => ['ru' => str_repeat('я', 256)]], 'meta_title.ru is longer than 255'];
        yield 'bad source' => [['source_url' => 'javascript:alert(1)'], 'Record 2 (bad): source_url: '];
        yield 'source on localhost' => [['source_url' => 'http://localhost/news'], 'Record 2 (bad): source_url: '];
        yield 'source with user and password' => [['source_url' => 'https://user:pass@example.com/news'], 'Record 2 (bad): source_url: '];
        yield 'source with user only' => [['source_url' => 'https://user@example.com/news'], 'Record 2 (bad): source_url: '];
        yield 'source too long' => [['source_url' => 'https://example.com/'.str_repeat('a', 2040)], 'Record 2 (bad): source_url: '];
        yield 'source is not a string' => [['source_url' => 5], 'Record 2 (bad): source_url must be a string or null'];
        yield 'too complex russian content' => [['content' => ['ru' => self::tooComplexHtml(), 'en' => 'Text']], 'Record 2 (bad): content.ru is HTML too complex'];
        yield 'too complex english content' => [['content' => ['ru' => 'Текст', 'en' => self::tooComplexHtml()]], 'Record 2 (bad): content.en is HTML too complex'];
        yield 'null character' => [['content' => ['ru' => "a\0b", 'en' => 'Text']], 'content.ru is longer than'];
    }

    /**
     * T-146: an offset outside "±HH:MM" is an error, a dry run reports it and nothing is written.
     */
    public function testWrongOffsetIsReportedByDryRunAndWritesNothing(): void
    {
        $file = $this->file([$this->record('bad', ['published_at' => '2026-12-01T10:00:00+03:60'])]);

        $dryRun = $this->runImport($file, ['--dry-run' => true]);
        self::assertSame(Command::FAILURE, $dryRun->getStatusCode());
        self::assertStringContainsString('Record 1 (bad): published_at is required: ISO 8601 with a time zone or YYYY-MM-DD.', $dryRun->getDisplay());

        $run = $this->runImport($file);
        self::assertSame(Command::FAILURE, $run->getStatusCode());
        self::assertStringContainsString('Nothing was written', $run->getDisplay());
        self::assertSame(0, $this->newsCount());
    }

    /**
     * T-146: valid offsets keep the moment they had before the offset check.
     */
    public function testValidOffsetsKeepTheirMoment(): void
    {
        $expected = [
            '2026-12-01T10:00:00+03:00' => '2026-12-01 07:00:00',
            '2026-12-01T10:00:00-12:00' => '2026-12-01 22:00:00',
            '2026-12-01T10:00:00+14:00' => '2026-11-30 20:00:00',
            '2026-12-01T10:00:00+23:59' => '2026-11-30 10:01:00',
            '2026-12-01T10:00:00+00:00' => '2026-12-01 10:00:00',
            '2026-12-01T10:00:00Z' => '2026-12-01 10:00:00',
            '2026-12-01T10:00:00+0300' => '2026-12-01 07:00:00',
            '2026-12-01' => '2026-12-01 12:00:00',
            '2026-01-31' => '2026-01-31 12:00:00',
        ];
        $records = [];

        foreach (array_keys($expected) as $index => $value) {
            $records[] = $this->record('offset-'.$index, ['published_at' => $value]);
        }

        $tester = $this->runImport($this->file($records));
        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());

        $stored = [];

        foreach (array_keys($expected) as $index => $value) {
            $stored[$value] = $this->connection()->fetchOne('SELECT published_at FROM news WHERE import_key = ?', ['offset-'.$index]);
        }

        self::assertSame($expected, $stored);
    }

    public function testSourceUrlErrorIsTheMessageOfTheAdminRule(): void
    {
        $violations = self::getContainer()->get(ValidatorInterface::class)->validate('http://localhost/news', new NewsSourceUrl());
        self::assertCount(1, $violations);

        $tester = $this->runImport($this->file([[...$this->record('bad'), 'source_url' => 'http://localhost/news']]));

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('Record 1 (bad): source_url: '.$violations->get(0)->getMessage(), $tester->getDisplay());
        self::assertStringNotContainsString('..', $tester->getDisplay());
    }

    private static function tooComplexHtml(): string
    {
        return implode('', array_map(static fn (int $number): string => '<p><b title='.$number.'>x', range(1, 1500)));
    }

    public function testBrokenFilesAreRejected(): void
    {
        $path = $this->tempFile('{"news": [');
        $tester = $this->runImport($path);
        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('not valid JSON', $tester->getDisplay());

        $tester = $this->runImport($this->tempFile('{"items": []}'));
        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('"news" list', $tester->getDisplay());

        $tester = $this->runImport('/nonexistent/news.json');
        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('Cannot read the file', $tester->getDisplay());
    }

    public function testShippedDataFileLoadsAtLeastFifteenNewsInBothLanguages(): void
    {
        foreach (['poe2', 'lineage-2', 'cs2', 'diablo-4', 'last-epoch'] as $slug) {
            $this->createGame($slug);
        }

        $tester = $this->runImport(null);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
        self::assertMatchesRegularExpression('/Created: (\d+), updated: 0, skipped: 0/', $tester->getDisplay());
        self::assertGreaterThanOrEqual(15, $this->newsCount());
        self::assertSame(0, $this->rowCount("SELECT COUNT(*) FROM news WHERE status <> 'published' OR content::jsonb->>'en' IS NULL OR title::jsonb->>'en' IS NULL"));
        self::assertSame(
            ['cs2' => 2, 'diablo-4' => 3, 'last-epoch' => 3, 'lineage-2' => 4, 'poe2' => 4],
            $this->gamesOfNews(),
            'T-118: at least 3 news for each new game and 1 for the others; T-138: only the 5 games of the site.',
        );
        self::assertSame(0, $this->rowCount('SELECT COUNT(*) FROM news WHERE game_id IS NOT NULL AND source_url IS NULL'), 'News of games link to their sources.');

        $again = $this->runImport(null);
        self::assertStringContainsString('Created: 0, updated: 0, skipped:', $again->getDisplay());

        foreach (['ru', 'en'] as $locale) {
            $this->request('GET', '/api/v1/news?per_page=50', headers: ['Accept-Language' => $locale]);
            self::assertGreaterThanOrEqual(15, \count($this->data()));
        }
    }

    /**
     * @return array<string, int>
     */
    private function gamesOfNews(): array
    {
        $counts = [];

        foreach ($this->connection()->fetchAllAssociative('SELECT g.slug, COUNT(*) AS total FROM news n JOIN games g ON g.id = n.game_id GROUP BY g.slug ORDER BY g.slug') as $row) {
            self::assertIsString($row['slug']);
            self::assertIsInt($row['total']);
            $counts[$row['slug']] = $row['total'];
        }

        return $counts;
    }

    /**
     * @param array<array-key, mixed> $item
     *
     * @return array<mixed>
     */
    private function gameOf(array $item): array
    {
        self::assertIsArray($item['game'] ?? null);

        return $item['game'];
    }

    /**
     * Moments the news pages and the sitemap show.
     *
     * @return list<array<string, mixed>>
     */
    private function snapshot(): array
    {
        return $this->connection()->fetchAllAssociative('SELECT id, published_at, updated_at, content_changed_at, title::text, content::text FROM news ORDER BY id');
    }

    private function rowCount(string $sql): int
    {
        $count = $this->connection()->fetchOne($sql);
        self::assertIsInt($count);

        return $count;
    }

    /**
     * @return array<mixed>
     */
    private function secondItem(): array
    {
        $item = $this->data()[1] ?? null;
        self::assertIsArray($item);

        return $item;
    }

    private function newsCount(): int
    {
        return $this->rowCount('SELECT COUNT(*) FROM news');
    }

    /**
     * Values of the column as stored, without a time zone.
     *
     * @param list<int> $ids
     *
     * @return list<mixed>
     */
    private function storedPublishedAt(array $ids): array
    {
        return array_map(fn (int $id): mixed => $this->connection()->fetchOne('SELECT published_at FROM news WHERE id = ?', [$id]), $ids);
    }

    /**
     * @param array<string, mixed> $override
     *
     * @return array<string, mixed>
     */
    private function record(string $key, array $override = []): array
    {
        return [
            'key' => $key,
            'published_at' => '2026-03-01',
            'game' => null,
            'source_url' => 'https://example.com/'.$key,
            'title' => ['ru' => 'Заголовок ru '.$key, 'en' => 'Title en '.$key],
            'short_description' => ['ru' => 'Кратко '.$key, 'en' => 'Short '.$key],
            'content' => ['ru' => "Текст ru {$key}\n\nВторой абзац", 'en' => "Text en {$key}\n\nSecond paragraph"],
            'meta_title' => ['ru' => 'Мета ru '.$key, 'en' => 'Meta en '.$key],
            'meta_description' => ['ru' => 'Описание ru '.$key, 'en' => 'Description en '.$key],
            'meta_keywords' => ['ru' => 'слово, '.$key, 'en' => 'word, '.$key],
            ...$override,
        ];
    }

    /**
     * @param list<array<string, mixed>> $records
     */
    private function file(array $records): string
    {
        return $this->tempFile(json_encode(['news' => $records], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE));
    }

    private function tempFile(string $contents): string
    {
        $path = sys_get_temp_dir().'/news-import-'.bin2hex(random_bytes(6)).'.json';
        file_put_contents($path, $contents);
        $this->files[] = $path;

        return $path;
    }

    public function testRecordLinkingToTheOriginalOfAnyNewsIsSkippedWithItsId(): void
    {
        $this->admin('POST', '/api/v1/admin/news', [
            'title' => ['ru' => 'Черновик'], 'content' => ['ru' => 'Текст'], 'status' => 'draft', 'source_url' => 'https://Store.Example.com/news/view/1/',
        ]);
        self::assertResponseStatusCodeSame(201);
        $draft = $this->intAt($this->data(), 'id');
        $this->admin('GET', '/api/v1/admin/news/'.$draft);
        $stored = $this->data();

        $file = $this->file([
            $this->record('same-original', ['source_url' => 'HTTPS://store.example.com/news/view/1#comments']),
            $this->record('new-one'),
        ]);

        foreach ([[], ['--update' => true], ['--dry-run' => true]] as $options) {
            $report = $this->jsonImport($file, $options);
            self::assertSame(
                ['key' => 'same-original', 'source_url' => 'HTTPS://store.example.com/news/view/1#comments', 'result' => 'duplicate_source_url', 'news_id' => $draft],
                $report['records'][0],
                'A draft created in the admin panel holds its original, with --update too.',
            );
        }

        self::assertSame(2, $this->newsCount());
        $this->admin('GET', '/api/v1/admin/news/'.$draft);
        self::assertSame($stored, $this->data());

        $text = $this->runImport($file);
        self::assertStringContainsString('Created: 0, updated: 0, skipped: 2', $text->getDisplay(), 'The text output keeps its counters: a duplicate is skipped.');
    }

    public function testJsonOutputGivesTheIdOfEveryNewsAndNullForADryRunCreation(): void
    {
        $this->createGame('poe2');
        $file = $this->file([$this->record('a', ['game' => 'poe2']), $this->record('b', ['source_url' => null])]);

        $preview = $this->jsonImport($file, ['--dry-run' => true]);
        self::assertSame([
            'dry_run' => true,
            'records' => [
                ['key' => 'a', 'source_url' => 'https://example.com/a', 'result' => 'created', 'news_id' => null],
                ['key' => 'b', 'source_url' => null, 'result' => 'created', 'news_id' => null],
            ],
            'totals' => ['created' => 2, 'updated' => 0, 'skipped' => 0, 'duplicate_source_url' => 0, 'key_conflict' => 0],
        ], $preview);
        self::assertSame(0, $this->newsCount());

        $created = $this->jsonImport($file);
        $ids = array_column($created['records'], 'news_id');
        self::assertSame(['created', 'created'], array_column($created['records'], 'result'));
        self::assertSame($this->connection()->fetchFirstColumn('SELECT id FROM news ORDER BY id'), $ids);
        self::assertFalse($created['dry_run']);

        $this->connection()->executeStatement("UPDATE news SET updated_at = '2026-06-01 00:00:00'");
        $before = $this->snapshot();
        $again = $this->jsonImport($file);
        self::assertSame(['skipped', 'skipped'], array_column($again['records'], 'result'));
        self::assertSame($ids, array_column($again['records'], 'news_id'), 'A repeated run names the news it found by the key.');
        self::assertSame(['created' => 0, 'updated' => 0, 'skipped' => 2, 'duplicate_source_url' => 0, 'key_conflict' => 0], $again['totals']);
        self::assertSame($before, $this->snapshot());
    }

    public function testKeyTakenByNewsWithAnotherOriginalIsAConflictWithoutUpdate(): void
    {
        $this->runImport($this->file([$this->record('a', ['source_url' => 'https://example.com/old'])]));
        $id = $this->connection()->fetchOne('SELECT id FROM news');
        $this->connection()->executeStatement("UPDATE news SET updated_at = '2026-06-01 00:00:00'");
        $before = $this->snapshot();

        $sameOriginal = $this->jsonImport($this->file([$this->record('a', ['source_url' => 'https://EXAMPLE.com/old/'])]));
        self::assertSame('skipped', $sameOriginal['records'][0]['result'], 'The same original written differently is not a conflict.');

        $file = $this->file([$this->record('a', ['source_url' => 'https://example.com/new'])]);
        $conflict = $this->jsonImport($file);
        self::assertSame(['key' => 'a', 'source_url' => 'https://example.com/new', 'result' => 'key_conflict', 'news_id' => $id], $conflict['records'][0]);
        self::assertSame(1, $conflict['totals']['key_conflict']);
        self::assertSame($before, $this->snapshot());

        $updated = $this->jsonImport($file, ['--update' => true]);
        self::assertSame(['key' => 'a', 'source_url' => 'https://example.com/new', 'result' => 'updated', 'news_id' => $id], $updated['records'][0]);
        self::assertSame('https://example.com/new', $this->connection()->fetchOne('SELECT source_url FROM news'));
    }

    public function testUpdateDoesNotMoveANewsToTheOriginalOfAnotherNews(): void
    {
        $this->runImport($this->file([$this->record('a'), $this->record('b')]));
        $first = $this->connection()->fetchOne("SELECT id FROM news WHERE import_key = 'a'");

        $report = $this->jsonImport($this->file([$this->record('b', ['source_url' => 'https://example.com/a/'])]), ['--update' => true]);

        self::assertSame(['key' => 'b', 'source_url' => 'https://example.com/a/', 'result' => 'duplicate_source_url', 'news_id' => $first], $report['records'][0]);
        self::assertSame('https://example.com/b', $this->connection()->fetchOne("SELECT source_url FROM news WHERE import_key = 'b'"));
    }

    public function testTheSameOriginalTwiceInTheFileIsAnError(): void
    {
        $file = $this->file([$this->record('a', ['source_url' => 'https://example.com/x']), $this->record('b', ['source_url' => 'https://Example.com/x/#top'])]);

        $tester = $this->runImport($file);
        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('Record 2 (b): source_url "https://Example.com/x/#top" is already used by record 1.', preg_replace('/\s+/', ' ', $tester->getDisplay()) ?? '');
        self::assertSame(0, $this->newsCount());

        $json = $this->runImport($file, ['--format' => 'json']);
        self::assertSame(Command::FAILURE, $json->getStatusCode());
        self::assertSame(['errors' => ['Record 2 (b): source_url "https://Example.com/x/#top" is already used by record 1.']], json_decode($json->getDisplay(), true, 16, \JSON_THROW_ON_ERROR));
    }

    public function testUnknownFormatIsRejected(): void
    {
        $tester = $this->runImport($this->file([$this->record('a')]), ['--format' => 'xml']);

        self::assertSame(Command::INVALID, $tester->getStatusCode());
        self::assertSame(0, $this->newsCount());
    }

    /**
     * @param array<string, bool|string> $options
     *
     * @return array{dry_run: bool, records: list<array{key: string, source_url: string|null, result: string, news_id: int|null}>, totals: array<string, int>}
     */
    private function jsonImport(string $file, array $options = []): array
    {
        $tester = $this->runImport($file, [...$options, '--format' => 'json']);
        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());

        /** @var array{dry_run: bool, records: list<array{key: string, source_url: string|null, result: string, news_id: int|null}>, totals: array<string, int>} $report */
        $report = json_decode($tester->getDisplay(), true, 16, \JSON_THROW_ON_ERROR);

        return $report;
    }

    /**
     * @param array<string, bool|string> $options
     */
    private function runImport(?string $file, array $options = []): CommandTester
    {
        $tester = new CommandTester((new Application($this->client->getKernel()))->find('app:news:import'));
        $tester->execute(null === $file ? $options : ['file' => $file, ...$options]);

        return $tester;
    }
}
