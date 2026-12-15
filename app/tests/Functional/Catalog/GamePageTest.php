<?php

declare(strict_types=1);

namespace App\Tests\Functional\Catalog;

/**
 * T-118: what a game page is built from — servers_total, filters of the visible servers, news of the game, indexing.
 * T-136: a game with a template is indexed with a description alone.
 */
final class GamePageTest extends CatalogAdminTestCase
{
    private const string DESCRIPTION_RU = 'Описание игры для её страницы.';
    private const string DESCRIPTION_EN = 'Description of the game for its page.';

    private string $administrator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->administrator = $this->administratorToken();
        $this->request('PUT', '/api/v1/admin/settings', ['site_url' => 'https://example.com'], $this->administrator);
        self::assertResponseIsSuccessful();
    }

    public function testServersTotalCountsVisibleServersWhateverTheGroupLimit(): void
    {
        $gameId = $this->createGame();
        $group = $this->group($gameId, 'new', 1);
        $this->catalog('lineage-2');
        self::assertSame(0, $this->data()['servers_total']);

        $this->place($this->server($gameId, 'First'), $group);
        $this->place($this->server($gameId, 'Second'), $group);
        $this->place($this->server($gameId, 'Hidden', active: false), $group);

        $this->catalog('lineage-2');
        self::assertSame(2, $this->data()['servers_total'], 'Cache was reset by the server changes.');
        $groups = $this->data()['groups'];
        self::assertIsArray($groups);
        self::assertIsArray($groups[0]);
        self::assertIsArray($groups[0]['servers']);
        self::assertCount(1, $groups[0]['servers'], 'The group limit still applies to the block.');

        $this->admin('PUT', '/api/v1/admin/server-groups/'.$group, ['game_id' => $gameId, 'code' => 'new', 'title' => ['ru' => 'Новые'], 'servers_limit' => 1, 'is_active' => false]);
        self::assertResponseIsSuccessful();
        $this->catalog('lineage-2');
        self::assertSame(0, $this->data()['servers_total'], 'A switched off group hides its servers.');
    }

    public function testFiltersFollowTheVisibleServers(): void
    {
        $gameId = $this->createGame();
        $templateId = $this->template($gameId);
        $group = $this->group($gameId, 'new');

        $this->request('GET', '/api/v1/games/lineage-2/filters');
        self::assertSame([], $this->data(), 'No servers, no filters.');

        $this->place($this->server($gameId, 'A', ['template_id' => $templateId, 'attributes' => [
            ['key' => 'chronicles', 'value' => 'interlude'], ['key' => 'modes', 'value' => ['pvp']], ['key' => 'pvp', 'value' => true], ['key' => 'region', 'value' => 'eu'],
        ]]), $group);
        $this->place($this->server($gameId, 'B', ['template_id' => $templateId, 'attributes' => [
            ['key' => 'chronicles', 'value' => 'high-five'], ['key' => 'modes', 'value' => ['pvp']], ['key' => 'pvp', 'value' => true], ['key' => 'region', 'value' => 'eu'],
        ]]), $group);
        $this->place($this->server($gameId, 'Switched off', ['template_id' => $templateId, 'attributes' => [
            ['key' => 'chronicles', 'value' => 'c4'], ['key' => 'modes', 'value' => ['pve']], ['key' => 'pvp', 'value' => false],
        ]], active: false), $group);

        $this->request('GET', '/api/v1/games/lineage-2/filters', headers: ['Accept-Language' => 'en']);
        self::assertSame([[
            'key' => 'chronicles',
            'type' => 'select',
            'label' => 'Chronicles',
            'options' => [['value' => 'high-five', 'label' => 'High Five', 'rate_group' => null], ['value' => 'interlude', 'label' => 'Interlude', 'rate_group' => null]],
        ]], $this->data(), 'One value and yes-only are not filters; options without visible servers are left out.');

        $this->place($this->server($gameId, 'C', ['template_id' => $templateId, 'attributes' => [
            ['key' => 'chronicles', 'value' => 'interlude'], ['key' => 'modes', 'value' => ['pve', 'pvp']], ['key' => 'pvp', 'value' => false],
        ]]), $group);

        $this->request('GET', '/api/v1/games/lineage-2/filters');
        self::assertSame(['chronicles', 'modes', 'pvp'], array_column($this->data(), 'key'));
        $modes = $this->data()[1];
        self::assertIsArray($modes);
        self::assertSame(['pvp', 'pve'], array_column(\is_array($modes['options']) ? $modes['options'] : [], 'value'), 'Template order.');

        $this->request('GET', '/api/v1/games/lineage-2/servers?chronicles=c4');
        self::assertResponseIsSuccessful();
        self::assertSame(0, $this->total(), 'An option without visible servers is still accepted by the search.');
    }

    public function testNewsOfTheGame(): void
    {
        $gameId = $this->createGame();
        $otherId = $this->createGame('poe2');
        $older = $this->news($gameId, 'Старая', '-2 days');
        $newer = $this->news($gameId, 'Новая', '-1 day');
        $this->news($otherId, 'Чужая', '-1 day');
        $this->news(null, 'Без игры', '-1 day');
        $this->news($gameId, 'Будущая', '+1 day');
        $this->admin('POST', '/api/v1/admin/news', ['title' => ['ru' => 'Черновик'], 'content' => ['ru' => 'Текст'], 'status' => 'draft', 'game_id' => $gameId]);
        self::assertResponseStatusCodeSame(201);

        $this->request('GET', '/api/v1/news?game=lineage-2&per_page=1');
        self::assertResponseIsSuccessful();
        self::assertSame([$newer], array_column($this->data(), 'id'));
        self::assertSame(['page' => 1, 'per_page' => 1, 'total' => 2], $this->json()['meta'] ?? null);

        $this->request('GET', '/api/v1/news?game=lineage-2&page=2&per_page=1');
        self::assertSame([$older], array_column($this->data(), 'id'));

        $this->request('GET', '/api/v1/news');
        self::assertSame(4, $this->total(), 'Without the parameter the list is unchanged.');

        foreach (['missing', 'Lineage-2', 'a:b', str_repeat('a', 101), str_repeat('a-', 3000).'a'] as $slug) {
            $this->request('GET', '/api/v1/news?game='.rawurlencode($slug));
            self::assertResponseStatusCodeSame(404, $slug);
            self::assertSame('not_found', $this->errorCode());
        }

        $this->switchOff($gameId);
        $this->request('GET', '/api/v1/news?game=lineage-2');
        self::assertResponseStatusCodeSame(404, 'Cache was reset by the game change.');
        $this->request('GET', '/api/v1/news');
        self::assertSame(4, $this->total(), 'News of a hidden game stay in the common list.');
    }

    public function testGameWithoutServersIsIndexedOnlyWithDescriptionAndNews(): void
    {
        $gameId = $this->createGame('diablo-4');
        $this->assertIndexed('diablo-4', false);

        $blockId = $this->description('diablo-4', ['ru' => self::DESCRIPTION_RU]);
        $this->news($gameId, 'Сезон', '-1 day');
        $this->assertIndexed('diablo-4', false, 'The description has no English text.');

        $this->admin('PUT', '/api/v1/admin/content-blocks/'.$blockId, ['code' => 'seo_game_diablo_4', 'content' => ['ru' => self::DESCRIPTION_RU, 'en' => self::DESCRIPTION_EN]]);
        self::assertResponseIsSuccessful();
        $this->assertIndexed('diablo-4', true);

        $this->admin('PUT', '/api/v1/admin/seo', ['page' => 'game', 'game_id' => $gameId, 'robots' => 'noindex,nofollow']);
        self::assertResponseIsSuccessful();
        $this->request('GET', '/api/v1/seo?page=game&slug=diablo-4');
        self::assertSame('noindex,nofollow', $this->data()['robots'], 'A manual value applies to an indexable game.');
        $this->admin('PUT', '/api/v1/admin/seo', ['page' => 'game', 'game_id' => $gameId, 'robots' => 'index,follow']);

        $this->admin('PUT', '/api/v1/admin/content-blocks/'.$blockId, ['code' => 'seo_game_diablo_4', 'content' => ['ru' => self::DESCRIPTION_RU, 'en' => self::DESCRIPTION_EN], 'is_active' => false]);
        $this->assertIndexed('diablo-4', false, 'A switched off description does not count; the manual value does not help.');
    }

    public function testGameWithoutNewsIsNotIndexedAndAServerIndexesIt(): void
    {
        $gameId = $this->createGame('minecraft');
        $this->description('minecraft', ['ru' => self::DESCRIPTION_RU, 'en' => self::DESCRIPTION_EN]);
        $this->news($gameId, 'Будущая', '+1 day');
        $this->assertIndexed('minecraft', false, 'A news not published yet does not count.');

        $this->place($this->server($gameId, 'Server'), $this->group($gameId, 'new'));
        $this->assertIndexed('minecraft', true);
    }

    /**
     * T-136: a game with servers of the community shows an empty server section and its description instead of news.
     */
    public function testGameWithATemplateIsIndexedWithADescriptionAndNoNews(): void
    {
        $gameId = $this->createGame('rust');
        $templateId = $this->template($gameId);
        $blockId = $this->description('rust', ['ru' => self::DESCRIPTION_RU]);
        $this->assertIndexed('rust', false, 'The description has no English text.');

        $this->admin('PUT', '/api/v1/admin/content-blocks/'.$blockId, ['code' => 'seo_game_rust', 'content' => ['ru' => self::DESCRIPTION_RU, 'en' => self::DESCRIPTION_EN]]);
        self::assertResponseIsSuccessful();
        $this->assertIndexed('rust', true, 'No servers and no news: the description is enough.');

        $this->admin('DELETE', '/api/v1/admin/attribute-templates/'.$templateId);
        self::assertResponseStatusCodeSame(204);
        $this->assertIndexed('rust', false, 'Without a template the game is a news game again, and it has no news.');
    }

    public function testSitemapDateOfAGameIsItsLatestNewsChange(): void
    {
        $gameId = $this->createGame('diablo-4');
        $this->description('diablo-4', ['ru' => self::DESCRIPTION_RU, 'en' => self::DESCRIPTION_EN]);
        $newsId = $this->news($gameId, 'Сезон', '-1 day');
        $this->connection()->executeStatement("UPDATE games SET updated_at = '2026-01-01 00:00:00' WHERE id = ?", [$gameId]);
        $this->connection()->executeStatement("UPDATE news SET updated_at = '2026-02-03 00:00:00' WHERE id = ?", [$newsId]);
        static::getContainer()->get('app.tagged_cache')->clear();

        self::assertStringContainsString("<loc>https://example.com/ru/games/diablo-4</loc>\n    <lastmod>2026-02-03</lastmod>", $this->sitemap());
    }

    public function testHiddenGameIsNotFoundEverywhere(): void
    {
        $gameId = $this->createGame('diablo-4');
        $this->description('diablo-4', ['ru' => self::DESCRIPTION_RU, 'en' => self::DESCRIPTION_EN]);
        $this->news($gameId, 'Сезон', '-1 day');
        $this->assertIndexed('diablo-4', true);

        $this->switchOff($gameId);

        foreach (['/api/v1/games/diablo-4', '/api/v1/games/diablo-4/catalog', '/api/v1/games/diablo-4/filters', '/api/v1/seo?page=game&slug=diablo-4', '/api/v1/news?game=diablo-4'] as $uri) {
            $this->request('GET', $uri);
            self::assertResponseStatusCodeSame(404, $uri);
        }
        self::assertStringNotContainsString('diablo-4', $this->sitemap());
        self::assertSame([], $this->blockCodes(), 'T-138: the description of a hidden game is not public.');

        $this->admin('GET', '/api/v1/admin/games/'.$gameId);
        $game = $this->data();
        $this->admin('PUT', '/api/v1/admin/games/'.$gameId, ['slug' => $game['slug'], 'name' => $game['name'], 'position' => $game['position'], 'is_active' => true]);
        self::assertResponseIsSuccessful();
        self::assertSame(['seo_game_diablo_4'], $this->blockCodes(), 'Switching the game on brings the description back.');
    }

    /**
     * T-138: other blocks do not depend on games; a description block without an active game is left out.
     */
    public function testDescriptionBlockIsPublicOnlyForAnActiveGame(): void
    {
        $this->createGame('diablo-4');
        $this->description('diablo-4', ['ru' => self::DESCRIPTION_RU]);
        $this->description('missing-game', ['ru' => self::DESCRIPTION_RU]);
        $this->admin('POST', '/api/v1/admin/content-blocks', ['code' => 'seo_home', 'content' => ['ru' => 'Главная']]);
        self::assertResponseStatusCodeSame(201);

        self::assertSame(['seo_game_diablo_4', 'seo_home'], $this->blockCodes());
    }

    /**
     * @return list<string>
     */
    private function blockCodes(): array
    {
        $this->request('GET', '/api/v1/content-blocks');
        self::assertResponseIsSuccessful();
        $codes = array_column($this->data(), 'code');
        sort($codes);

        return array_values(array_filter($codes, is_string(...)));
    }

    private function assertIndexed(string $slug, bool $indexed, string $message = ''): void
    {
        $this->request('GET', '/api/v1/seo?page=game&slug='.$slug);
        self::assertResponseIsSuccessful();
        $robots = $this->data()['robots'];
        self::assertIsString($robots);
        self::assertSame($indexed, !str_starts_with($robots, 'noindex'), $message.' robots: '.$robots);

        $sitemap = $this->sitemap();
        foreach (['ru', 'en'] as $language) {
            self::assertSame($indexed, str_contains($sitemap, '<loc>https://example.com/'.$language.'/games/'.$slug.'</loc>'), $message.' sitemap '.$language);
        }
    }

    private function sitemap(): string
    {
        $this->request('GET', '/api/v1/seo/sitemap.xml');
        self::assertResponseIsSuccessful();

        return (string) $this->client->getResponse()->getContent();
    }

    private function catalog(string $slug): void
    {
        $this->request('GET', '/api/v1/games/'.$slug.'/catalog');
        self::assertResponseIsSuccessful();
    }

    private function total(): mixed
    {
        $meta = $this->json()['meta'] ?? null;
        self::assertIsArray($meta);

        return $meta['total'] ?? null;
    }

    /**
     * Chronicles (select), modes (multi_select), pvp (boolean), region (select) — all filterable.
     */
    private function template(int $gameId): int
    {
        $this->admin('POST', '/api/v1/admin/attribute-templates', [
            'game_id' => $gameId,
            'name' => 'Lineage 2',
            'fields' => [
                ['key' => 'chronicles', 'type' => 'select', 'label' => ['ru' => 'Хроники', 'en' => 'Chronicles'], 'filterable' => true, 'position' => 1, 'options' => [
                    ['value' => 'high-five', 'label' => ['ru' => 'High Five']],
                    ['value' => 'interlude', 'label' => ['ru' => 'Interlude']],
                    ['value' => 'c4', 'label' => ['ru' => 'C4']],
                ]],
                ['key' => 'modes', 'type' => 'multi_select', 'label' => ['ru' => 'Режимы'], 'filterable' => true, 'position' => 2, 'options' => [
                    ['value' => 'pvp', 'label' => ['ru' => 'PvP']],
                    ['value' => 'pve', 'label' => ['ru' => 'PvE']],
                ]],
                ['key' => 'pvp', 'type' => 'boolean', 'label' => ['ru' => 'PvP-сервер'], 'filterable' => true, 'position' => 3],
                ['key' => 'region', 'type' => 'select', 'label' => ['ru' => 'Регион'], 'filterable' => true, 'position' => 4, 'options' => [
                    ['value' => 'eu', 'label' => ['ru' => 'EU']],
                    ['value' => 'ru', 'label' => ['ru' => 'RU']],
                ]],
            ],
        ]);
        self::assertResponseStatusCodeSame(201);

        return $this->intAt($this->data(), 'id');
    }

    private function group(int $gameId, string $code, ?int $serversLimit = null): int
    {
        $this->admin('POST', '/api/v1/admin/server-groups', ['game_id' => $gameId, 'code' => $code, 'title' => ['ru' => 'Новые'], 'servers_limit' => $serversLimit]);
        self::assertResponseStatusCodeSame(201);

        return $this->intAt($this->data(), 'id');
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function server(int $gameId, string $name, array $fields = [], bool $active = true): int
    {
        $this->admin('POST', '/api/v1/admin/servers', ['game_id' => $gameId, 'name' => $name, 'url' => 'https://example.com', 'is_active' => $active] + $fields);
        self::assertResponseStatusCodeSame(201, (string) $this->client->getResponse()->getContent());

        return $this->intAt($this->data(), 'id');
    }

    private function place(int $serverId, int $groupId): void
    {
        $this->admin('POST', '/api/v1/admin/placements', $this->placementBody($serverId, $groupId));
        self::assertResponseStatusCodeSame(201);
    }

    private function news(?int $gameId, string $title, string $publishedAt): int
    {
        $this->admin('POST', '/api/v1/admin/news', [
            'title' => ['ru' => $title, 'en' => $title],
            'content' => ['ru' => 'Текст', 'en' => 'Text'],
            'status' => 'published',
            'published_at' => (new \DateTimeImmutable($publishedAt))->format(\DATE_ATOM),
            'game_id' => $gameId,
        ]);
        self::assertResponseStatusCodeSame(201, (string) $this->client->getResponse()->getContent());

        return $this->intAt($this->data(), 'id');
    }

    /**
     * @param array<string, string> $content
     */
    private function description(string $slug, array $content): int
    {
        $this->admin('POST', '/api/v1/admin/content-blocks', ['code' => 'seo_game_'.str_replace('-', '_', $slug), 'title' => ['ru' => 'Об игре'], 'content' => $content]);
        self::assertResponseStatusCodeSame(201, (string) $this->client->getResponse()->getContent());

        return $this->intAt($this->data(), 'id');
    }

    private function switchOff(int $gameId): void
    {
        $this->admin('GET', '/api/v1/admin/games/'.$gameId);
        $game = $this->data();
        $this->admin('PUT', '/api/v1/admin/games/'.$gameId, ['slug' => $game['slug'], 'name' => $game['name'], 'position' => $game['position'], 'is_active' => false]);
        self::assertResponseIsSuccessful();
    }
}
