<?php

declare(strict_types=1);

namespace App\Tests\Functional\Seeding;

use App\Catalog\Domain\GameRepository;
use App\Catalog\Domain\Model\Game;
use App\Catalog\Domain\Model\ServerGroup;
use App\Catalog\Domain\Model\ServerGroupDisplayMode;
use App\Catalog\Domain\Model\ServerGroupSortMode;
use App\Catalog\Domain\ServerGroupRepository;
use App\Shared\Domain\LocalizedText;
use App\Tests\Functional\Catalog\CatalogAdminTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Lies in its own directory on purpose: PHPUnit runs it after NewsTest, which asserts the peak memory of the whole process
 * and has a margin of a few megabytes.
 */
final class ImportGamesTest extends CatalogAdminTestCase
{
    /** T-138: the only game with servers of the community left in the shipped data file. */
    private const array SLUGS = ['cs2'];

    /** T-118: games without templates and groups (league cards of T-135 are added by another command). */
    private const array NEWS_SLUGS = ['diablo-4', 'last-epoch'];

    /** T-138: games removed from the site. */
    private const array REMOVED_SLUGS = ['minecraft', 'gta-v-rp', 'rust', 'world-of-warcraft', 'aion-2', 'black-desert', 'albion-online'];

    /** T-135: games with the card of the current season, T-137: their texts speak about the season. */
    private const array SEASON_CARD_SLUGS = ['diablo-4', 'last-epoch'];

    protected function setUp(): void
    {
        parent::setUp();

        (new Filesystem())->remove((string) static::getContainer()->getParameter('app.import_report_directory'));

        $now = new \DateTimeImmutable();
        $container = static::getContainer();
        foreach ([['lineage-2', 1], ['poe2', 2]] as [$slug, $position]) {
            $game = new Game($slug, new LocalizedText(['ru' => $slug]), $position, true, $now);
            $container->get(GameRepository::class)->save($game);
            $container->get(ServerGroupRepository::class)->save(new ServerGroup($game, 'popular', new LocalizedText(['ru' => 'Топ']), 1, true, null, ServerGroupSortMode::CreatedAt, ServerGroupDisplayMode::List, $now));
        }
    }

    public function testPreviewWritesNothing(): void
    {
        $output = $this->import([]);

        self::assertStringContainsString('Would be created: 5 game(s)', $output, 'Three new games, the logo of Lineage 2 and logo, SEO and description of poe2.');
        self::assertSame(2, $this->rows('games'));
        self::assertSame(0, $this->rows('attribute_templates'));
        self::assertSame(0, $this->rows('seo_entries'));
        self::assertSame(0, $this->rows('media_files'));
        self::assertDirectoryDoesNotExist((string) static::getContainer()->getParameter('app.import_report_directory'));
    }

    public function testExecuteCreatesGamesTemplatesGroupsSeoAndLogos(): void
    {
        $before = $this->protectedSnapshot();

        $output = $this->import(['--execute' => true]);

        self::assertStringContainsString('Created: 5 game(s)', $output);
        self::assertSame(['lineage-2', 'poe2', 'cs2', 'diablo-4', 'last-epoch'], $this->connection()->fetchFirstColumn('SELECT slug FROM games ORDER BY position, id'));
        self::assertSame(5, $this->rows('games', 'is_active = true AND logo_id IS NOT NULL'));
        self::assertSame(2, $this->rows('games', "position BETWEEN 8 AND 12 AND slug IN ('".implode("', '", self::NEWS_SLUGS)."')"));
        self::assertSame(1, $this->rows('attribute_templates'));
        self::assertSame(4, $this->rows('seo_entries', "page_key LIKE 'game:%' AND robots IS NULL AND canonical_url IS NULL AND h1 IS NOT NULL"), 'All games but Lineage 2.');
        self::assertSame(4, $this->rows('cms_content_blocks', "code LIKE 'seo_game_%' AND is_active = true"));
        self::assertSame(5, $this->rows('media_files'));
        self::assertSame(1, $this->rows('server_groups', "code = 'new' AND servers_limit = 30 AND sort_mode = 'created_at' AND display_mode = 'list' AND is_active = true"));
        self::assertSame(3, $this->rows('server_groups', "code = 'popular' AND servers_limit IS NULL"), 'one new group and the two existing ones');
        self::assertSame(1, $this->rows('server_groups', "code = 'popular' AND sort_mode = 'likes_count_desc' AND is_active = true"));
        self::assertSame($before, $this->protectedSnapshot(), 'Lineage 2 and poe2 keep their name, position, groups and templates');
        self::assertSame(0, $this->rows('server_groups', "game_id IN (SELECT id FROM games WHERE slug IN ('".implode("', '", self::NEWS_SLUGS)."'))"));
        self::assertSame(1, preg_match('/Report file: (\S+)/', $output, $match));
        self::assertFileExists($match[1]);
    }

    public function testTemplatesFollowTheSpecification(): void
    {
        $this->import(['--execute' => true]);

        $required = [];
        foreach (self::SLUGS as $slug) {
            $fields = $this->fields($slug);
            foreach ($fields as $field) {
                if ($field['required']) {
                    $required[$slug][] = $field['key'];
                }
                self::assertTrue(!$field['filterable'] || \in_array($field['type'], ['select', 'multi_select', 'boolean'], true), $slug.'.'.$field['key']);
                self::assertArrayHasKey('ru', $field['label']);
                self::assertArrayHasKey('en', $field['label']);
            }
        }

        self::assertSame(['cs2' => ['ip']], $required);
        self::assertSame(['ip', 'mode', 'country', 'slots', 'map', 'skins', 'vip'], array_column($this->fields('cs2'), 'key'), 'T-118: fields of the monitoringcs2.com API.');
    }

    public function testRepeatedRunChangesNothing(): void
    {
        $this->import(['--execute' => true]);
        $counts = $this->counts();

        $output = $this->import(['--execute' => true]);

        self::assertStringContainsString('Created: 0 game(s)', $output);
        self::assertStringContainsString('Complete already: 5', $output);
        self::assertStringContainsString('Nothing was created', $output);
        self::assertSame($counts, $this->counts());
        self::assertStringContainsString('Complete already: 5', $this->import(['--update' => true]));
    }

    public function testRestoresOnlyMissingPartsAndKeepsEdits(): void
    {
        $this->import(['--execute' => true]);
        $this->connection()->executeStatement("DELETE FROM server_groups WHERE code = 'new' AND game_id = (SELECT id FROM games WHERE slug = 'cs2')");
        $this->connection()->executeStatement("DELETE FROM seo_entries WHERE page_key = 'game:' || (SELECT id FROM games WHERE slug = 'cs2')");
        $this->connection()->executeStatement("UPDATE server_groups SET servers_limit = 5 WHERE code = 'popular' AND game_id = (SELECT id FROM games WHERE slug = 'cs2')");

        $preview = $this->import([]);
        self::assertStringContainsString('Would be created: 1 game(s)', $preview);
        self::assertStringContainsString('group:new, seo', $preview);

        $this->import(['--execute' => true]);

        self::assertSame(1, $this->rows('server_groups', "code = 'new'"));
        self::assertSame(4, $this->rows('seo_entries'));
        self::assertSame(1, $this->rows('attribute_templates'));
        self::assertSame(5, $this->rows('media_files'));
        self::assertSame(1, $this->rows('server_groups', "code = 'popular' AND servers_limit = 5"), 'an edited group is not overwritten');
    }

    /**
     * T-138: a game hidden in the admin panel stays hidden after "--update", and games removed from the data file are not touched.
     */
    public function testUpdateDoesNotBringBackHiddenGames(): void
    {
        $now = new \DateTimeImmutable();
        static::getContainer()->get(GameRepository::class)->save(new Game('rust', new LocalizedText(['ru' => 'Rust']), 5, false, $now));
        $this->import(['--execute' => true]);
        $this->connection()->executeStatement("UPDATE games SET is_active = false WHERE slug = 'cs2'");
        $this->admin('PUT', '/api/v1/admin/seo', ['page' => 'game', 'game_id' => $this->id("SELECT id FROM games WHERE slug = 'cs2'", []), 'meta_title' => ['ru' => 'Старый', 'en' => 'Old']]);
        self::assertResponseIsSuccessful();

        $output = $this->import(['--execute' => true, '--update' => true]);

        self::assertStringContainsString('Updated: 1 game(s)', $output);
        self::assertSame(['cs2', 'rust'], $this->connection()->fetchFirstColumn('SELECT slug FROM games WHERE is_active = false ORDER BY slug'));
        self::assertSame(0, $this->rows('seo_entries', "page_key = 'game:' || (SELECT id FROM games WHERE slug = 'rust')"));
        self::assertSame(1, $this->rows('games', "slug = 'rust' AND logo_id IS NULL"));
    }

    public function testGamesAreVisibleOnThePublicApiAndInTheSitemap(): void
    {
        $this->import(['--execute' => true]);

        $this->request('PUT', '/api/v1/admin/settings', [
            'site_name' => ['ru' => 'Топ серверов', 'en' => 'Server Top'],
            'site_url' => 'https://example.com',
            'default_meta_description' => ['ru' => 'Общее описание', 'en' => 'Default description'],
        ], $this->administratorToken());
        self::assertResponseIsSuccessful();

        $this->request('GET', '/api/v1/games');
        self::assertResponseIsSuccessful();
        self::assertSame(['lineage-2', 'poe2', 'cs2', 'diablo-4', 'last-epoch'], array_column($this->data(), 'slug'));

        $this->request('GET', '/api/v1/games/cs2/filters');
        self::assertResponseIsSuccessful();
        $this->request('GET', '/api/v1/games/cs2/catalog');
        self::assertResponseIsSuccessful();
        foreach (self::REMOVED_SLUGS as $slug) {
            $this->request('GET', '/api/v1/games/'.$slug);
            self::assertResponseStatusCodeSame(404, $slug);
        }

        $this->request('GET', '/api/v1/seo/sitemap.xml');
        $xml = (string) $this->client->getResponse()->getContent();
        foreach (self::SLUGS as $slug) {
            self::assertStringContainsString('/en/games/'.$slug.'<', $xml, 'T-136: a server section with a description is indexed without servers and news.');
        }
        foreach (self::NEWS_SLUGS as $slug) {
            self::assertStringNotContainsString('/games/'.$slug.'<', $xml, 'T-118: no news loaded yet, so not indexed.');
        }

        $this->request('GET', '/api/v1/seo?page=game&slug=cs2', headers: ['Accept-Language' => 'en']);
        self::assertResponseIsSuccessful();
        self::assertSame(['CS2 Servers: Catalog and Ranking', 'Counter-Strike 2 Servers', 'index,follow'], [$this->data()['meta_title'], $this->data()['h1'], $this->data()['robots']]);
    }

    /**
     * T-136: pages of the games with servers and of the league card do not speak about news.
     * T-137: nor do the pages of Diablo IV and Last Epoch with the card of the current season.
     */
    public function testServerSectionTextsDoNotMentionNews(): void
    {
        $this->import(['--execute' => true]);

        foreach (['poe2', ...self::SLUGS, ...self::SEASON_CARD_SLUGS] as $slug) {
            foreach (['ru' => 'новост', 'en' => 'news'] as $language => $word) {
                $this->request('GET', '/api/v1/seo?page=game&slug='.$slug, headers: ['Accept-Language' => $language]);
                self::assertResponseIsSuccessful();
                $seo = $this->data();
                $this->request('GET', '/api/v1/content-blocks', headers: ['Accept-Language' => $language]);
                self::assertResponseIsSuccessful();
                $block = array_column($this->data(), null, 'code')['seo_game_'.str_replace('-', '_', $slug)] ?? null;
                self::assertIsArray($block, $slug);

                foreach ([$seo['meta_title'], $seo['meta_description'], $seo['meta_keywords'], $seo['h1'], $block['title'], $block['content']] as $text) {
                    self::assertIsString($text, $slug.' '.$language);
                    self::assertStringNotContainsStringIgnoringCase($word, $text, $slug.' '.$language);
                }
            }
        }
    }

    /**
     * T-137: the shipped games with the card of the current season are indexed by the card, without news.
     */
    public function testSeasonCardGamesAreIndexedWithoutNews(): void
    {
        $this->import(['--execute' => true]);
        $tester = new CommandTester((new Application($this->client->getKernel()))->find('app:import:season-cards'));
        $tester->execute(['--execute' => true]);
        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::assertSame(0, $this->rows('news'));

        $this->request('PUT', '/api/v1/admin/settings', ['site_url' => 'https://example.com'], $this->administratorToken());
        self::assertResponseIsSuccessful();
        $this->request('GET', '/api/v1/seo/sitemap.xml');
        $xml = (string) $this->client->getResponse()->getContent();

        foreach (['diablo-4' => 'Diablo IV', 'last-epoch' => 'Last Epoch'] as $slug => $name) {
            foreach (['ru' => 'текущий сезон', 'en' => 'Current Season'] as $language => $season) {
                $this->request('GET', '/api/v1/seo?page=game&slug='.$slug, headers: ['Accept-Language' => $language]);
                self::assertResponseIsSuccessful();
                self::assertSame([$name.': '.$season, 'index,follow'], [$this->data()['h1'], $this->data()['robots']], $slug.' '.$language);
                self::assertStringContainsString('<loc>https://example.com/'.$language.'/games/'.$slug.'</loc>', $xml);
            }
            $this->request('GET', '/api/v1/games/'.$slug.'/catalog');
            self::assertSame(1, $this->data()['servers_total'], $slug);
        }
    }

    public function testServerCanBeAddedToTheNewGame(): void
    {
        $this->import(['--execute' => true]);

        $gameId = $this->id("SELECT id FROM games WHERE slug = 'cs2'", []);
        $templateId = $this->id('SELECT id FROM attribute_templates WHERE game_id = ?', [$gameId]);
        $attributes = [['key' => 'ip', 'value' => ['ru' => '127.0.0.1:27015']], ['key' => 'mode', 'value' => ['5v5', 'public']], ['key' => 'country', 'value' => 'ru'], ['key' => 'slots', 'value' => 32]];
        $this->admin('POST', '/api/v1/admin/servers', ['game_id' => $gameId, 'template_id' => $templateId, 'name' => 'Test cs2', 'url' => 'https://example.com', 'attributes' => $attributes]);
        self::assertResponseStatusCodeSame(201, (string) $this->client->getResponse()->getContent());

        $this->admin('POST', '/api/v1/admin/servers', ['game_id' => $gameId, 'template_id' => $templateId, 'name' => 'No address', 'url' => 'https://example.com', 'attributes' => [['key' => 'country', 'value' => 'ru']]]);
        self::assertResponseStatusCodeSame(422);

        $this->admin('POST', '/api/v1/admin/servers', ['game_id' => $gameId, 'template_id' => $templateId, 'name' => 'Wrong option', 'url' => 'https://example.com', 'attributes' => [['key' => 'ip', 'value' => ['ru' => 'x']], ['key' => 'country', 'value' => 'moon']]]);
        self::assertResponseStatusCodeSame(422);
    }

    public function testWrongDataFileFails(): void
    {
        $tester = new CommandTester((new Application($this->client->getKernel()))->find('app:import:games'));
        $tester->execute(['--file' => '/nonexistent/games.json']);

        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString('does not exist', $tester->getDisplay());
    }

    public function testProtectedGameInTheDataFileIsRejected(): void
    {
        $directory = sys_get_temp_dir().'/games-import-'.bin2hex(random_bytes(4));
        mkdir($directory.'/logos', 0o775, true);
        /** @var array{games: list<array<string, mixed>>} $data */
        $data = json_decode((string) file_get_contents(__DIR__.'/../../../data/games/games.json'), true, 512, \JSON_THROW_ON_ERROR);
        $cs2 = array_values(array_filter($data['games'], static fn (array $game): bool => 'cs2' === $game['slug']))[0];
        $data['games'] = [['slug' => 'lineage-2'] + $cs2];
        file_put_contents($directory.'/games.json', json_encode($data, \JSON_THROW_ON_ERROR));
        copy(__DIR__.'/../../../data/games/logos/cs2.png', $directory.'/logos/cs2.png');

        $tester = new CommandTester((new Application($this->client->getKernel()))->find('app:import:games'));
        $tester->execute(['--file' => $directory.'/games.json', '--execute' => true]);
        (new Filesystem())->remove($directory);

        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString('its template must not be changed', $tester->getDisplay());
        self::assertSame(2, $this->rows('games'));
    }

    /**
     * @param array<string, mixed> $options
     */
    private function import(array $options): string
    {
        $tester = new CommandTester((new Application($this->client->getKernel()))->find('app:import:games'));
        $tester->execute($options);
        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());

        return $tester->getDisplay();
    }

    /**
     * @return list<array{key: string, type: string, label: array<string, string>, required: bool, filterable: bool, position: int, options: list<array{value: string, label: array<string, string>}>}>
     */
    private function fields(string $slug): array
    {
        $json = $this->connection()->fetchOne('SELECT t.fields FROM attribute_templates t JOIN games g ON g.id = t.game_id WHERE g.slug = ?', [$slug]);
        self::assertIsString($json);
        /** @var list<array{key: string, type: string, label: array<string, string>, required: bool, filterable: bool, position: int, options: list<array{value: string, label: array<string, string>}>}> $fields */
        $fields = json_decode($json, true, 512, \JSON_THROW_ON_ERROR);

        return $fields;
    }

    /**
     * @return array<string, int>
     */
    private function counts(): array
    {
        $counts = [];
        foreach (['games', 'attribute_templates', 'server_groups', 'seo_entries', 'media_files'] as $table) {
            $counts[$table] = $this->rows($table);
        }

        return $counts;
    }

    /**
     * @param list<int|string> $params
     */
    private function id(string $sql, array $params): int
    {
        $id = $this->connection()->fetchOne($sql, $params);
        self::assertIsInt($id);

        return $id;
    }

    private function protectedSnapshot(): string
    {
        return json_encode([
            $this->connection()->fetchAllAssociative("SELECT slug, name, position, is_active FROM games WHERE slug IN ('lineage-2', 'poe2') ORDER BY id"),
            $this->connection()->fetchAllAssociative("SELECT * FROM server_groups WHERE game_id IN (SELECT id FROM games WHERE slug IN ('lineage-2', 'poe2')) ORDER BY id"),
            $this->connection()->fetchAllAssociative("SELECT * FROM attribute_templates WHERE game_id IN (SELECT id FROM games WHERE slug IN ('lineage-2', 'poe2')) ORDER BY id"),
        ], \JSON_THROW_ON_ERROR);
    }

    private function rows(string $table, string $where = 'true'): int
    {
        $value = $this->connection()->fetchOne(\sprintf('SELECT COUNT(*) FROM %s WHERE %s', $table, $where));
        self::assertIsScalar($value);

        return (int) $value;
    }
}
