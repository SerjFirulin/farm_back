<?php

declare(strict_types=1);

namespace App\Tests\Functional\News;

use App\Tests\Functional\Catalog\CatalogAdminTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * T-140: "app:news:sources" lists the originals already used by news of any status, read only.
 */
final class NewsSourcesCommandTest extends CatalogAdminTestCase
{
    public function testListsNewsOfAnyStatusWithASourceUrl(): void
    {
        $poe = $this->createGame('poe2');
        $this->createGame('cs2');
        $published = $this->news(['status' => 'published', 'published_at' => '2026-12-01T07:00:00+00:00', 'game_id' => $poe, 'source_url' => 'https://store.steampowered.com/news/app/2694490/view/1']);
        $draft = $this->news(['status' => 'draft', 'source_url' => 'https://t.me/s/Lineage2Russia/5/']);
        $scheduled = $this->news(['status' => 'published', 'published_at' => '2999-01-01T00:00:00+00:00', 'game_id' => $poe, 'source_url' => 'https://example.com/later']);
        $this->news(['status' => 'published']);
        $this->connection()->executeStatement("UPDATE news SET updated_at = '2026-06-01 00:00:00'");
        $before = $this->connection()->fetchAllAssociative('SELECT * FROM news ORDER BY id');

        self::assertSame([
            ['id' => $published, 'source_url' => 'https://store.steampowered.com/news/app/2694490/view/1', 'game' => 'poe2', 'status' => 'published', 'published_at' => '2026-12-01T07:00:00+00:00'],
            ['id' => $draft, 'source_url' => 'https://t.me/s/Lineage2Russia/5/', 'game' => null, 'status' => 'draft', 'published_at' => null],
            ['id' => $scheduled, 'source_url' => 'https://example.com/later', 'game' => 'poe2', 'status' => 'published', 'published_at' => '2999-01-01T00:00:00+00:00'],
        ], $this->sources([]));

        self::assertSame([$published, $scheduled], array_column($this->sources(['--game' => 'poe2']), 'id'));
        self::assertSame([], $this->sources(['--game' => 'cs2']));
        self::assertSame($before, $this->connection()->fetchAllAssociative('SELECT * FROM news ORDER BY id'), 'The command only reads.');
    }

    public function testEmptyCatalogGivesAnEmptyList(): void
    {
        self::assertSame([], $this->sources([]));
    }

    public function testUnknownGameIsAnError(): void
    {
        $tester = $this->tester();
        $tester->execute(['--game' => 'poe-2']);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('Game "poe-2" is not in the catalog', $tester->getDisplay());
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function news(array $fields): int
    {
        $this->admin('POST', '/api/v1/admin/news', ['title' => ['ru' => 'Заголовок'], 'content' => ['ru' => 'Текст'], ...$fields]);
        self::assertResponseStatusCodeSame(201);

        return $this->intAt($this->data(), 'id');
    }

    /**
     * @param array<string, string> $options
     *
     * @return list<array<string, mixed>>
     */
    private function sources(array $options): array
    {
        $tester = $this->tester();
        $tester->execute($options);
        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());

        /** @var list<array<string, mixed>> $list */
        $list = json_decode($tester->getDisplay(), true, 16, \JSON_THROW_ON_ERROR);

        return $list;
    }

    private function tester(): CommandTester
    {
        return new CommandTester((new Application($this->client->getKernel()))->find('app:news:sources'));
    }
}
