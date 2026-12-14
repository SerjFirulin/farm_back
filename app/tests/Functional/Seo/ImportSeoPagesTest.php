<?php

declare(strict_types=1);

namespace App\Tests\Functional\Seo;

use App\Tests\Functional\Catalog\CatalogAdminTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * T-122: default SEO of the Lineage 2 rate group pages and the openings page, and the new SEO of the Lineage 2 game page.
 */
final class ImportSeoPagesTest extends CatalogAdminTestCase
{
    private const array PAGES = ['rates/x1', 'rates/x2-x10', 'rates/x11-x100', 'rates/x101-x9999', 'rates/x10k-plus', 'new-servers'];

    private int $gameId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gameId = $this->createGame();
    }

    public function testPreviewWritesNothing(): void
    {
        $output = $this->import(false);

        self::assertStringContainsString('Would be created: 6 page(s) ('.implode(', ', self::PAGES).')', $output);
        self::assertStringContainsString('Game page fields to update: 3 (meta_title, h1, meta_keywords)', $output);
        self::assertSame(0, $this->connection()->fetchOne('SELECT count(*) FROM seo_entries'));
    }

    public function testCreatesEntriesWithDefaultTextsOnce(): void
    {
        $this->saveOldGamePageSeo();

        $output = $this->import(true);
        self::assertStringContainsString('Created: 6 page(s)', $output);
        self::assertStringContainsString('Game page fields updated: 3 (meta_title, h1, meta_keywords)', $output);

        $pages = $this->pagesFile();
        $entries = $this->rateGroupEntries();
        self::assertEqualsCanonicalizing(['x1', 'x2-x10', 'x11-x100', 'x101-x9999', 'x10k-plus'], array_keys($entries));

        foreach ($entries as $code => $entry) {
            $this->assertDefaultEntry($entry, $pages['rates/'.$code]);
        }

        $this->admin('GET', '/api/v1/admin/seo?page_type=new_servers');
        $this->assertDefaultEntry($this->first(), $pages['new-servers']);

        $game = $this->gameEntry();
        $replacement = $this->gamePageFile();
        self::assertSame($replacement['meta_title']['to'], $game['meta_title']);
        self::assertSame($replacement['h1']['to'], $game['h1']);
        self::assertSame($replacement['meta_keywords']['to'], $game['meta_keywords']);
        self::assertSame(['ru' => 'Описание', 'en' => 'Description'], $game['meta_description'], 'Other fields stay.');
        self::assertStringNotContainsString('новые сервера л2', json_encode($game['meta_keywords'], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE));

        $this->request('GET', '/api/v1/seo?page=game&slug=lineage-2', headers: ['Accept-Language' => 'ru']);
        self::assertSame($replacement['meta_title']['to']['ru'], $this->data()['meta_title'], 'The cache is reset.');

        $before = $this->connection()->fetchAllAssociative('SELECT * FROM seo_entries ORDER BY id');
        $output = $this->import(true);
        self::assertStringContainsString('Created: 0 page(s)', $output);
        self::assertStringContainsString('SEO entry exists, not touched: 6', $output);
        self::assertStringContainsString('Game page fields updated: 0', $output);
        self::assertStringContainsString('Nothing was changed.', $output);
        self::assertSame($before, $this->connection()->fetchAllAssociative('SELECT * FROM seo_entries ORDER BY id'));
    }

    public function testValuesEditedInAdminPanelStay(): void
    {
        $this->import(true);
        $this->admin('PUT', '/api/v1/admin/seo', ['page' => 'rate_group', 'game_id' => $this->gameId, 'rate_group' => 'x1', 'meta_title' => ['ru' => 'Ручной']]);
        self::assertResponseIsSuccessful();
        $this->admin('PUT', '/api/v1/admin/seo', ['page' => 'game', 'game_id' => $this->gameId, 'meta_title' => ['ru' => 'Свой title'], 'h1' => $this->gamePageFile()['h1']['from']]);
        self::assertResponseIsSuccessful();

        $output = $this->import(true);

        self::assertStringContainsString('Created: 0 page(s)', $output);
        self::assertStringContainsString('Game page fields updated: 2 (h1, meta_keywords)', $output);
        self::assertStringContainsString('Game page fields edited in the admin panel, not touched: 1 (meta_title)', $output);
        $game = $this->gameEntry();
        self::assertSame(['ru' => 'Свой title'], $game['meta_title']);
        self::assertSame($this->gamePageFile()['h1']['to'], $game['h1']);

        $x1 = $this->rateGroupEntries()['x1'];
        self::assertSame(['ru' => 'Ручной'], $x1['meta_title']);
        self::assertNull($x1['h1']);
    }

    /**
     * @return array<string, array<mixed>> rate group => entry
     */
    private function rateGroupEntries(): array
    {
        $this->admin('GET', '/api/v1/admin/seo?page_type=rate_group&per_page=100');
        $entries = [];

        foreach ($this->data() as $entry) {
            self::assertIsArray($entry);
            self::assertIsString($entry['rate_group']);
            $entries[$entry['rate_group']] = $entry;
        }

        return $entries;
    }

    public function testFailsWithoutTheGame(): void
    {
        $this->connection()->executeStatement('DELETE FROM games');

        $tester = $this->tester();
        $tester->execute(['--execute' => true]);

        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString('Game "lineage-2" does not exist', $tester->getDisplay());
    }

    /**
     * @param array<mixed>                         $entry
     * @param array<string, array<string, string>> $texts language => field => text
     */
    private function assertDefaultEntry(array $entry, array $texts): void
    {
        $field = static fn (string $name): array => ['ru' => $texts['ru'][$name] ?? null, 'en' => $texts['en'][$name] ?? null];

        self::assertSame(
            [$this->gameId, $field('title'), $field('description'), null, $field('h1'), $field('text_title'), $field('text'), null, null, null, null, null],
            [$entry['game_id'], $entry['meta_title'], $entry['meta_description'], $entry['meta_keywords'], $entry['h1'], $entry['text_title'], $entry['text'],
                $entry['og_title'], $entry['og_description'], $entry['og_image'], $entry['canonical_url'], $entry['robots']],
        );
    }

    private function saveOldGamePageSeo(): void
    {
        $old = $this->gamePageFile();
        $this->admin('PUT', '/api/v1/admin/seo', [
            'page' => 'game',
            'game_id' => $this->gameId,
            'meta_title' => $old['meta_title']['from'],
            'meta_description' => ['ru' => 'Описание', 'en' => 'Description'],
            'meta_keywords' => $old['meta_keywords']['from'],
            'h1' => $old['h1']['from'],
        ]);
        self::assertResponseIsSuccessful();
    }

    /**
     * @return array<mixed>
     */
    private function gameEntry(): array
    {
        $this->admin('GET', '/api/v1/admin/seo?page_type=game');

        return $this->first();
    }

    /**
     * @return array<string, array<string, array<string, string>>> page => language => field => text
     */
    private function pagesFile(): array
    {
        return $this->jsonFile('app.landing_pages_seo_file');
    }

    /**
     * @return array<string, array<string, array<string, string>>> field => from|to => language => text
     */
    private function gamePageFile(): array
    {
        return $this->jsonFile('app.game_page_seo_file');
    }

    /**
     * Both data files have three levels of objects with strings at the bottom.
     *
     * @return array<string, array<string, array<string, string>>>
     */
    private function jsonFile(string $parameter): array
    {
        $file = static::getContainer()->getParameter($parameter);
        self::assertIsString($file);
        $data = json_decode((string) file_get_contents($file), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);
        $result = [];

        foreach ($data as $first => $level) {
            self::assertIsArray($level);

            foreach ($level as $second => $texts) {
                self::assertIsArray($texts);

                foreach ($texts as $third => $text) {
                    self::assertIsString($text);
                    $result[(string) $first][(string) $second][(string) $third] = $text;
                }
            }
        }

        return $result;
    }

    private function import(bool $execute): string
    {
        $tester = $this->tester();
        $tester->execute($execute ? ['--execute' => true] : []);
        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());

        return $tester->getDisplay();
    }

    private function tester(): CommandTester
    {
        return new CommandTester((new Application($this->client->getKernel()))->find('app:import:seo-pages'));
    }
}
