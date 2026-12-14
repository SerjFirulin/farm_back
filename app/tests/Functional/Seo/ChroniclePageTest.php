<?php

declare(strict_types=1);

namespace App\Tests\Functional\Seo;

use App\Tests\Functional\Catalog\CatalogAdminTestCase;

final class ChroniclePageTest extends CatalogAdminTestCase
{
    private const string SERVERS = '/api/v1/games/lineage-2/servers?sort=likes_count&order=desc&per_page=30&chronicles=';
    private const string CHRONICLES = '/api/v1/games/lineage-2/chronicles';
    private const string SEO = '/api/v1/seo?page=chronicle&slug=lineage-2&chronicle=';

    private int $gameId;
    private int $templateId;
    private int $groupId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->request('PUT', '/api/v1/admin/settings', [
            'site_name' => ['ru' => 'Топ серверов', 'en' => 'Server Top'],
            'site_url' => 'https://example.com',
            'default_meta_description' => ['ru' => 'Общее описание', 'en' => 'Default description'],
        ], $this->administratorToken());
        self::assertResponseIsSuccessful();

        $this->gameId = $this->createGame();
        $this->templateId = $this->createTemplate($this->gameId);
        $this->groupId = $this->createGroup($this->gameId);
    }

    public function testServersAreOrderedStrictlyByLikes(): void
    {
        $this->placedServer('Premium', 'interlude', 10, ['type' => 'premium', 'position' => 1]);
        $this->placedServer('Equal older', 'interlude', 50);
        $this->placedServer('Equal newer', 'interlude', 50);
        $this->placedServer('Leader', 'interlude', 100);
        $this->placedServer('Other chronicle', 'high-five', 500);

        self::assertSame(['Leader', 'Equal newer', 'Equal older', 'Premium'], $this->serverNames('interlude'));
        self::assertSame(4, $this->page('interlude')['servers_count']);
    }

    public function testOnlyServersShownInCatalogAreCounted(): void
    {
        $this->server('Without placement', 'interlude');
        $ended = $this->placedServer('Ended', 'interlude');
        $this->connection()->executeStatement("UPDATE placements SET expires_at = starts_at + INTERVAL '1 hour' WHERE id = ?", [$ended['placement']]);
        $this->placedServer('Not started', 'interlude', 0, ['starts_at' => $this->date('+1 day')]);
        $this->placedServer('Inactive', 'interlude', 0, [], false);
        $disabled = $this->placedServer('Disabled placement', 'interlude');
        $this->admin('POST', '/api/v1/admin/placements/'.$disabled['placement'].'/disable');
        self::assertResponseIsSuccessful();
        $this->admin('POST', '/api/v1/admin/server-groups', ['game_id' => $this->gameId, 'code' => 'hidden', 'title' => ['ru' => 'Скрыта'], 'is_active' => false]);
        self::assertResponseStatusCodeSame(201);
        $hiddenGroupId = $this->intAt($this->data(), 'id');
        $this->place($this->server('Inactive group', 'interlude'), $hiddenGroupId);

        self::assertSame([], $this->serverNames('interlude'));
        self::assertSame(0, $this->page('interlude')['servers_count']);

        $visible = $this->placedServer('Visible', 'interlude');
        $this->place($visible['server'], $this->createGroup($this->gameId, 'popular'));

        self::assertSame(['Visible'], $this->serverNames('interlude'));
        self::assertSame(1, $this->page('interlude')['servers_count'], 'A server with two placements is counted once.');
    }

    public function testServerWithSeveralChroniclesIsOnEachPage(): void
    {
        $this->changeChroniclesField('multi_select', ['high-five', 'interlude', 'essence']);
        $this->placedServer('Both', ['high-five', 'interlude'], 5);
        $this->placedServer('One', ['interlude'], 10);

        self::assertSame(['Both'], $this->serverNames('high-five'));
        self::assertSame(['One', 'Both'], $this->serverNames('interlude'));
        self::assertSame([], $this->serverNames('essence'));
        self::assertSame([['high-five', 1], ['interlude', 2]], $this->listedChronicles());
    }

    public function testChronicleListAndPage(): void
    {
        self::assertSame([], $this->listedChronicles());

        $this->placedServer('Scryde', 'interlude');

        $this->request('GET', self::CHRONICLES);
        self::assertSame([['code' => 'interlude', 'name' => 'Interlude', 'servers_count' => 1]], $this->data(), 'Empty chronicles are not listed.');
        self::assertSame([
            'game' => ['id' => $this->gameId, 'slug' => 'lineage-2', 'name' => 'Lineage 2', 'logo_url' => null],
            'code' => 'interlude',
            'name' => 'Interlude',
            'servers_count' => 1,
            'text_title' => null,
            'text' => null,
        ], $this->page('interlude'));
    }

    public function testCodeOfDigitsAndCodesEqualToApiPathsWork(): void
    {
        $this->changeChroniclesField('select', ['2', 'servers']);
        $this->placedServer('Digits', '2');
        $this->placedServer('Path', 'servers');

        self::assertSame([['2', 1], ['servers', 1]], $this->listedChronicles());
        self::assertSame('2', $this->page('2')['code']);
        self::assertSame('servers', $this->page('servers')['code']);
        self::assertSame('https://example.com/ru/games/lineage-2/2', $this->seo('2')['canonical_url']);
        self::assertStringContainsString('/ru/games/lineage-2/2</loc>', $this->sitemap());
        $this->saveSeo('2', ['h1' => ['ru' => 'Цифры']]);
        self::assertSame('Цифры', $this->seo('2')['h1']);
    }

    public function testUnknownChronicleIsNotFound(): void
    {
        $this->placedServer('Scryde', 'interlude');
        $this->createGame('other');
        $inactive = $this->createGame('inactive');
        $this->createTemplate($inactive);
        $this->admin('PUT', '/api/v1/admin/games/'.$inactive, ['slug' => 'inactive', 'name' => ['ru' => 'Inactive'], 'is_active' => false]);
        self::assertResponseIsSuccessful();

        $paths = [
            'lineage-2' => ['classic', 'Interlude', 'INTERLUDE', 'a:b', '%FF', '%00', 'interlude%0A', 'interlude,high-five'],
            'other' => ['interlude'],
            'inactive' => ['interlude'],
            'missing' => ['interlude'],
            'Lineage-2' => ['interlude'],
            'a:b' => ['interlude'],
            '%00' => ['interlude'],
        ];

        foreach ($paths as $slug => $codes) {
            foreach ($codes as $code) {
                foreach (['/api/v1/games/'.$slug.'/chronicles/'.$code, '/api/v1/seo?page=chronicle&slug='.$slug.'&chronicle='.$code] as $uri) {
                    $this->request('GET', $uri);
                    self::assertResponseStatusCodeSame(404, $uri);
                    self::assertSame('not_found', $this->errorCode());
                }
            }
        }

        foreach (['inactive', 'missing'] as $slug) {
            $this->request('GET', '/api/v1/games/'.$slug.'/chronicles');
            self::assertResponseStatusCodeSame(404);
        }

        foreach (['', '&slug=lineage-2', '&chronicle=interlude'] as $query) {
            $this->request('GET', '/api/v1/seo?page=chronicle'.$query);
            self::assertResponseStatusCodeSame(404);
        }
    }

    public function testGeneratedSeo(): void
    {
        $this->placedServer('Scryde', 'interlude');
        $alternates = [
            ['hreflang' => 'ru', 'url' => 'https://example.com/ru/games/lineage-2/interlude'],
            ['hreflang' => 'en', 'url' => 'https://example.com/en/games/lineage-2/interlude'],
            ['hreflang' => 'x-default', 'url' => 'https://example.com/ru/games/lineage-2/interlude'],
        ];

        self::assertSame([
            'meta_title' => 'Топ серверов Lineage 2 Interlude',
            'meta_description' => 'Серверы Lineage 2 Interlude по числу лайков: рейты и даты открытия в одном списке.',
            'meta_keywords' => null,
            'h1' => 'Топ серверов Lineage 2 Interlude',
            'canonical_url' => 'https://example.com/ru/games/lineage-2/interlude',
            'robots' => 'index,follow',
            'og_title' => 'Топ серверов Lineage 2 Interlude',
            'og_description' => 'Серверы Lineage 2 Interlude по числу лайков: рейты и даты открытия в одном списке.',
            'og_image_url' => null,
            'og_image_width' => null,
            'og_image_height' => null,
            'site_name' => 'Топ серверов',
            'og_locale' => 'ru_RU',
            'og_locale_alternates' => ['en_US'],
            'alternates' => $alternates,
        ], $this->seo('interlude'));

        $english = $this->seo('interlude', 'en');
        self::assertSame('Top Lineage 2 Interlude Servers', $english['meta_title']);
        self::assertSame('Top Lineage 2 Interlude Servers', $english['h1']);
        self::assertSame('Lineage 2 Interlude servers sorted by likes, with rates and opening dates in one list.', $english['meta_description']);
        self::assertSame('https://example.com/en/games/lineage-2/interlude', $english['canonical_url']);
        self::assertSame($alternates, $english['alternates']);
    }

    public function testImageIsManualOneOrSiteImageButNeverGameLogo(): void
    {
        $this->placedServer('Scryde', 'interlude');
        $siteImage = $this->createMediaFile();
        $logo = $this->createMediaFile('image/png', 256, 256);
        $cover = $this->createMediaFile('image/jpeg', 1600, 840);
        $siteImageUrl = $this->mediaUrl($siteImage);
        $coverUrl = $this->mediaUrl($cover);

        $this->request('PUT', '/api/v1/admin/settings', ['site_url' => 'https://example.com', 'og_image_id' => $siteImage], $this->administratorToken('owner@example.com'));
        self::assertResponseIsSuccessful();
        $seo = $this->seo('interlude&list_page=2', 'en');
        self::assertSame([$siteImageUrl, 1200, 630], [$seo['og_image_url'], $seo['og_image_width'], $seo['og_image_height']]);
        self::assertSame(['en_US', []], [$seo['og_locale'], $seo['og_locale_alternates']], 'No alternates from the second list page.');

        $this->admin('PUT', '/api/v1/admin/games/'.$this->gameId, ['slug' => 'lineage-2', 'name' => ['ru' => 'Lineage 2', 'en' => 'Lineage 2'], 'logo_id' => $logo]);
        self::assertResponseIsSuccessful();

        foreach ([$this->seo('interlude'), $this->gameSeo()] as $page) {
            self::assertSame([$siteImageUrl, 1200, 630], [$page['og_image_url'], $page['og_image_width'], $page['og_image_height']], 'T-124: the game logo is not used.');
        }

        $this->saveSeo('interlude', ['og_image_id' => $cover]);
        $this->admin('PUT', '/api/v1/admin/seo', ['page' => 'game', 'game_id' => $this->gameId, 'og_image_id' => $cover]);
        self::assertResponseIsSuccessful();

        foreach ([$this->seo('interlude'), $this->gameSeo()] as $page) {
            self::assertSame([$coverUrl, 1600, 840], [$page['og_image_url'], $page['og_image_width'], $page['og_image_height']], 'The own image of the page wins.');
        }
    }

    public function testSecondListPage(): void
    {
        $this->placedServer('Scryde', 'interlude');

        $generated = $this->seo('interlude&list_page=2', 'en');
        self::assertSame('Top Lineage 2 Interlude Servers — page 2', $generated['meta_title']);
        self::assertSame($generated['meta_title'], $generated['og_title']);
        self::assertSame('Top Lineage 2 Interlude Servers', $generated['h1']);
        self::assertSame('https://example.com/en/games/lineage-2/interlude?page=2', $generated['canonical_url']);
        self::assertSame('index,follow', $generated['robots']);
        self::assertSame([], $generated['alternates']);
        self::assertSame($this->seo('interlude'), $this->seo('interlude&list_page=1'));

        $this->saveSeo('interlude', [
            'meta_title' => ['ru' => 'Ручной'],
            'og_title' => ['ru' => 'Для соцсетей'],
            'canonical_url' => 'https://example.com/manual',
        ]);
        $first = $this->seo('interlude');
        self::assertSame(['Ручной', 'https://example.com/manual'], [$first['meta_title'], $first['canonical_url']]);
        $third = $this->seo('interlude&list_page=3');
        self::assertSame('Ручной — страница 3', $third['meta_title']);
        self::assertSame('Для соцсетей', $third['og_title']);
        self::assertSame('https://example.com/ru/games/lineage-2/interlude?page=3', $third['canonical_url']);

        foreach (['0', '-1', 'abc', '2147483648', '999999999999999999', '99999999999999999999999'] as $invalid) {
            $this->request('GET', self::SEO.'interlude&list_page='.$invalid);
            self::assertResponseStatusCodeSame(422, $invalid);
            self::assertSame(['list_page'], $this->violationFields());
        }
    }

    public function testEmptyChronicleIsNotIndexedUntilServerAppears(): void
    {
        $this->saveSeo('interlude', ['robots' => 'index,follow']);

        self::assertSame(0, $this->page('interlude')['servers_count']);
        self::assertSame('noindex,follow', $this->seo('interlude')['robots']);
        self::assertSame('noindex,follow', $this->seo('interlude&list_page=2')['robots']);
        self::assertStringNotContainsString('/lineage-2/interlude', $this->sitemap());

        $ids = $this->placedServer('Scryde', 'interlude');
        self::assertSame(1, $this->page('interlude')['servers_count']);
        self::assertSame('index,follow', $this->seo('interlude')['robots']);
        self::assertStringContainsString('/lineage-2/interlude<', $this->sitemap());

        $this->admin('POST', '/api/v1/admin/placements/'.$ids['placement'].'/disable');
        self::assertResponseIsSuccessful();
        self::assertSame(0, $this->page('interlude')['servers_count']);
        self::assertSame('noindex,follow', $this->seo('interlude')['robots']);
        self::assertStringNotContainsString('/lineage-2/interlude', $this->sitemap());
    }

    public function testScheduledPlacementAppearsWithoutCacheReset(): void
    {
        $this->placedServer('Soon', 'interlude', 0, ['starts_at' => $this->date('+3 seconds')]);
        self::assertSame([], $this->listedChronicles());
        self::assertSame(0, $this->page('interlude')['servers_count']);
        self::assertSame('noindex,follow', $this->seo('interlude')['robots']);
        self::assertStringNotContainsString('/lineage-2/interlude', $this->sitemap());

        sleep(5);

        self::assertSame([['interlude', 1]], $this->listedChronicles());
        self::assertSame(1, $this->page('interlude')['servers_count']);
        self::assertSame('index,follow', $this->seo('interlude')['robots']);
        self::assertStringContainsString('/lineage-2/interlude<', $this->sitemap());
    }

    public function testSitemapListsChroniclesInBothLanguages(): void
    {
        $this->placedServer('Scryde', 'interlude');

        $xml = $this->sitemap();
        self::assertNotFalse(simplexml_load_string($xml));
        $today = (new \DateTimeImmutable())->format('Y-m-d');

        foreach (['ru', 'en'] as $locale) {
            self::assertStringContainsString(
                "  <url>\n"
                ."    <loc>https://example.com/$locale/games/lineage-2/interlude</loc>\n"
                ."    <lastmod>$today</lastmod>\n"
                ."    <xhtml:link rel=\"alternate\" hreflang=\"ru\" href=\"https://example.com/ru/games/lineage-2/interlude\"/>\n"
                ."    <xhtml:link rel=\"alternate\" hreflang=\"en\" href=\"https://example.com/en/games/lineage-2/interlude\"/>\n"
                ."    <xhtml:link rel=\"alternate\" hreflang=\"x-default\" href=\"https://example.com/ru/games/lineage-2/interlude\"/>\n"
                ."  </url>\n",
                $xml,
                'T-124: lastmod is the latest change of the visible servers of the chronicle.',
            );
        }

        self::assertStringNotContainsString('high-five', $xml);
        self::assertStringNotContainsString('chronicles=', $xml);
        self::assertStringNotContainsString('?page=', $xml);
    }

    public function testSitemapDatesAreLatestChangesOfVisibleServers(): void
    {
        $interlude = $this->placedServer('Interlude', 'interlude');
        $highFive = $this->placedServer('High Five', 'high-five');
        $hidden = $this->server('Without placement', 'interlude');
        $ended = $this->placedServer('Ended', 'interlude');
        $this->connection()->executeStatement("UPDATE games SET updated_at = '2026-01-01 00:00:00'");
        $this->connection()->executeStatement("UPDATE placements SET starts_at = '2026-01-01 00:00:00', updated_at = '2026-01-01 00:00:00'");
        $this->connection()->executeStatement("UPDATE servers SET updated_at = '2026-01-02 00:00:00'");
        $this->setServerChange($interlude['server'], '2026-01-05');
        $this->setServerChange($hidden, '2026-03-01');
        $this->setServerChange($ended['server'], '2026-03-01');
        $this->connection()->executeStatement("UPDATE placements SET expires_at = '2026-01-03 00:00:00' WHERE id = ?", [$ended['placement']]);

        self::assertSame(
            ['/games/lineage-2' => '2026-01-05', '/games/lineage-2/high-five' => '2026-01-02', '/games/lineage-2/interlude' => '2026-01-05'],
            $this->sitemapDates(),
            'Only servers shown in the catalog count; the game page takes all of them.',
        );

        $this->connection()->executeStatement("UPDATE placements SET starts_at = '2026-01-10 00:00:00' WHERE id = ?", [$highFive['placement']]);
        self::assertSame(
            ['/games/lineage-2' => '2026-01-10', '/games/lineage-2/high-five' => '2026-01-10', '/games/lineage-2/interlude' => '2026-01-05'],
            $this->sitemapDates(),
            'A placement starting by date is a change of the page.',
        );

        $this->connection()->executeStatement("UPDATE placements SET updated_at = '2026-01-12 00:00:00' WHERE id = ?", [$interlude['placement']]);
        self::assertSame('2026-01-12', $this->sitemapDates()['/games/lineage-2/interlude'] ?? null, 'An edited placement is a change of the page.');

        $this->saveSeo('interlude', ['text' => ['ru' => 'Текст']]);
        $today = (new \DateTimeImmutable())->format('Y-m-d');
        self::assertSame(
            ['/games/lineage-2' => '2026-01-12', '/games/lineage-2/high-five' => '2026-01-10', '/games/lineage-2/interlude' => $today],
            $this->sitemapDates(),
            'The own SEO and text of the chronicle page count for it only.',
        );

        $this->admin('PUT', '/api/v1/admin/servers/'.$highFive['server'], $this->serverBody('High Five', 'high-five', 0));
        self::assertResponseIsSuccessful();
        $dates = $this->sitemapDates();
        self::assertSame([$today, $today], [$dates['/games/lineage-2'] ?? null, $dates['/games/lineage-2/high-five'] ?? null], 'An edited server is a change of the page.');
    }

    public function testFilteredGamePageSeoIsUnchanged(): void
    {
        $this->placedServer('Scryde', 'interlude');

        $this->request('GET', '/api/v1/seo?page=game&slug=lineage-2', headers: ['Accept-Language' => 'ru']);
        $game = $this->data();
        $this->request('GET', '/api/v1/seo?page=game&slug=lineage-2&chronicles=interlude&chronicle=interlude&list_page=2', headers: ['Accept-Language' => 'ru']);
        self::assertSame($game, $this->data());
        self::assertSame('index,follow', $game['robots']);
        self::assertSame('https://example.com/ru/games/lineage-2', $game['canonical_url']);
        self::assertSame('Lineage 2 — Топ серверов', $game['meta_title']);
    }

    public function testLikeRefreshesListAndSitemap(): void
    {
        $older = $this->placedServer('Older', 'interlude', 1);
        $this->placedServer('Newer', 'interlude', 1);
        $token = $this->userToken('player@example.com');
        self::assertSame(['Newer', 'Older'], $this->serverNames('interlude'));
        $this->page('interlude');
        $this->seo('interlude');
        $this->changeGameBehindCache();

        $this->request('POST', '/api/v1/servers/'.$older['server'].'/like', token: $token);
        self::assertResponseIsSuccessful();

        self::assertSame(['Older', 'Newer'], $this->serverNames('interlude'));
        $this->assertCacheWasReset();
        self::assertSame('Топ серверов Changed Interlude', $this->seo('interlude')['meta_title']);
    }

    public function testServerChangeMovesItBetweenPages(): void
    {
        $ids = $this->placedServer('Scryde', 'interlude');
        self::assertSame([['interlude', 1]], $this->listedChronicles());
        self::assertSame(1, $this->page('interlude')['servers_count']);
        self::assertSame('noindex,follow', $this->seo('high-five')['robots']);
        self::assertStringContainsString('/lineage-2/interlude<', $this->sitemap());

        $this->admin('PUT', '/api/v1/admin/servers/'.$ids['server'], $this->serverBody('Scryde', 'high-five', 0));
        self::assertResponseIsSuccessful();

        self::assertSame([['high-five', 1]], $this->listedChronicles());
        self::assertSame(0, $this->page('interlude')['servers_count']);
        self::assertSame('index,follow', $this->seo('high-five')['robots']);
        self::assertStringNotContainsString('/lineage-2/interlude', $this->sitemap());
        self::assertStringContainsString('/lineage-2/high-five<', $this->sitemap());

        $this->admin('PUT', '/api/v1/admin/servers/'.$ids['server'], ['is_active' => false] + $this->serverBody('Scryde', 'high-five', 0));
        self::assertResponseIsSuccessful();
        self::assertSame([], $this->listedChronicles());
        self::assertStringNotContainsString('/lineage-2/high-five', $this->sitemap());
    }

    public function testManualSeoAndTextReplaceGeneratedOnes(): void
    {
        $this->placedServer('Scryde', 'interlude');
        $this->page('interlude');
        $this->seo('interlude');
        $this->changeGameBehindCache();
        $text = "<script>alert(1)</script>\n\nВторой & последний";

        $saved = $this->saveSeo('interlude', [
            'meta_title' => ['ru' => 'Заголовок', 'en' => 'Title'],
            'meta_description' => ['ru' => 'Описание'],
            'meta_keywords' => ['ru' => 'ключи', 'en' => 'keys'],
            'h1' => ['ru' => 'H1', 'en' => 'H1 en'],
            'text_title' => ['ru' => 'Как выбрать', 'en' => 'How to choose'],
            'text' => ['ru' => $text],
        ]);
        $id = $this->intAt($saved, 'id');
        self::assertSame('chronicle', $saved['page']);
        self::assertSame($this->gameId, $saved['game_id']);
        self::assertSame('interlude', $saved['chronicle']);
        self::assertSame(['ru' => 'Как выбрать', 'en' => 'How to choose'], $saved['text_title']);
        self::assertSame(['ru' => $text], $saved['text'], 'The text is stored as typed.');
        $this->assertCacheWasReset();
        self::assertSame('Заголовок', $this->seo('interlude')['meta_title']);

        $seo = $this->seo('interlude', 'en');
        self::assertSame(['Title', 'Описание', 'keys', 'H1 en', 'Title', 'Описание'], [$seo['meta_title'], $seo['meta_description'], $seo['meta_keywords'], $seo['h1'], $seo['og_title'], $seo['og_description']]);
        $page = $this->page('interlude', 'en');
        self::assertSame(['How to choose', $text], [$page['text_title'], $page['text']], 'Without a translation the Russian text is shown.');

        $this->admin('GET', '/api/v1/admin/seo?page_type=chronicle');
        self::assertSame([$saved], $this->data());

        $replaced = $this->saveSeo('interlude', ['text_title' => ['ru' => 'Без текста']]);
        self::assertSame($id, $replaced['id'], 'One entry per chronicle.');
        self::assertNull($replaced['text']);
        self::assertNull($this->page('interlude')['text_title'], 'A heading without a text is not shown.');

        self::assertNotSame($id, $this->saveSeo('high-five', ['text' => ['ru' => 'Другая хроника']])['id']);
        self::assertSame('Другая хроника', $this->page('high-five')['text']);
        self::assertNull($this->page('high-five')['text_title']);

        $this->saveSeo('interlude', ['text' => ['ru' => 'Временный']]);
        self::assertSame('Временный', $this->page('interlude')['text']);
        $this->admin('DELETE', '/api/v1/admin/seo/'.$id);
        self::assertResponseStatusCodeSame(204);
        self::assertNull($this->page('interlude')['text']);
        self::assertSame('Другая хроника', $this->page('high-five')['text']);
    }

    public function testPreviousSeoRequestsKeepWorking(): void
    {
        $pages = ['home' => null, 'news' => null, 'game' => $this->gameId];

        foreach ($pages as $page => $gameId) {
            $body = [
                'page' => $page,
                'game_id' => $gameId,
                'meta_title' => ['ru' => 'Заголовок '.$page, 'en' => 'Title '.$page],
                'meta_description' => null,
                'meta_keywords' => ['ru' => 'ключи'],
                'h1' => ['ru' => 'H1'],
                'og_title' => null,
                'og_description' => null,
                'og_image_id' => null,
                'canonical_url' => null,
                'robots' => 'index,follow',
            ];
            $this->admin('PUT', '/api/v1/admin/seo', $body);
            self::assertResponseIsSuccessful();
            $saved = $this->data();
            self::assertSame($body['meta_title'], $saved['meta_title']);
            self::assertSame($gameId, $saved['game_id']);
            self::assertSame([null, null, null], [$saved['chronicle'], $saved['text_title'], $saved['text']]);

            $this->admin('PUT', '/api/v1/admin/seo', ['robots' => 'noindex,follow'] + $body);
            self::assertSame($saved['id'], $this->data()['id'], 'The entry is replaced.');

            $this->request('GET', '/api/v1/seo?slug=lineage-2&page='.$page, headers: ['Accept-Language' => 'en']);
            self::assertSame(['Title '.$page, 'noindex,follow'], [$this->data()['meta_title'], $this->data()['robots']]);
            self::assertCount(15, $this->data(), 'Public SEO has no new fields besides the Open Graph ones of T-016.');
        }
    }

    public function testAdminRejectsInvalidChroniclePages(): void
    {
        $this->admin('PUT', '/api/v1/admin/seo', ['page' => 'game', 'game_id' => $this->gameId, 'h1' => ['ru' => 'Игра']]);
        self::assertResponseIsSuccessful();
        $text = ['ru' => 'Текст'];

        $mismatched = [
            ['page' => 'chronicle'],
            ['page' => 'chronicle', 'game_id' => $this->gameId],
            ['page' => 'chronicle', 'chronicle' => 'interlude'],
            ['page' => 'game', 'game_id' => $this->gameId, 'chronicle' => 'interlude'],
            ['page' => 'game', 'chronicle' => (string) $this->gameId],
            ['page' => 'home', 'chronicle' => 'interlude'],
            ['page' => 'home', 'text' => $text],
            ['page' => 'news', 'text_title' => $text],
            ['page' => 'game', 'game_id' => $this->gameId, 'text' => $text],
        ];

        foreach ($mismatched as $body) {
            $this->admin('PUT', '/api/v1/admin/seo', $body);
            self::assertResponseStatusCodeSame(422);
            self::assertSame('invalid_seo_page', $this->errorCode(), json_encode($body, \JSON_THROW_ON_ERROR));
        }

        $valid = ['page' => 'chronicle', 'game_id' => $this->gameId, 'chronicle' => 'interlude'];
        $this->admin('PUT', '/api/v1/admin/seo', ['chronicle' => 'classic'] + $valid);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('unknown_chronicle', $this->errorCode());
        self::assertSame(['chronicle'], $this->violationFields());

        $malformed = [
            ['chronicle', 'Interlude'],
            ['chronicle', 'a:b'],
            ['chronicle', str_repeat('a', 44)],
            ['text', ['ru' => ' ']],
            ['text', ['ru' => str_repeat('я', 10001)]],
            ['text_title', ['ru' => '']],
        ];

        foreach ($malformed as [$field, $value]) {
            $this->admin('PUT', '/api/v1/admin/seo', [$field => $value] + $valid);
            self::assertResponseStatusCodeSame(422);
            self::assertSame('validation_failed', $this->errorCode());
            self::assertContains(\is_array($value) ? $field.'.ru' : $field, $this->violationFields());
        }

        $this->admin('PUT', '/api/v1/admin/seo', ['game_id' => 999] + $valid);
        self::assertResponseStatusCodeSame(404);

        $this->request('PUT', '/api/v1/admin/seo', $valid);
        self::assertResponseStatusCodeSame(401);
        $this->request('PUT', '/api/v1/admin/seo', $valid, $this->userToken('player@example.com'));
        self::assertResponseStatusCodeSame(401);

        $this->admin('GET', '/api/v1/admin/seo');
        self::assertSame(['game'], array_column($this->data(), 'page'), 'Rejected requests changed nothing.');
        self::assertSame(['ru' => 'Игра'], $this->first()['h1']);
    }

    public function testRemovedChronicleIsNotFoundAndItsEntryStaysInAdmin(): void
    {
        $longCode = str_repeat('a', 43);
        $this->placedServer('Scryde', 'interlude');
        $this->changeChroniclesField('select', ['interlude', $longCode]);
        $id = $this->intAt($this->saveSeo('interlude', ['text' => ['ru' => 'Текст']]), 'id');
        $this->saveSeo($longCode, ['text' => ['ru' => 'Самый длинный код']]);
        self::assertSame('Самый длинный код', $this->page($longCode)['text']);
        self::assertSame('Текст', $this->page('interlude')['text']);
        self::assertStringContainsString('/lineage-2/interlude<', $this->sitemap());

        $this->changeChroniclesField('select', [$longCode]);
        $this->request('GET', self::CHRONICLES.'/interlude');
        self::assertResponseStatusCodeSame(404);
        $this->request('GET', self::SEO.'interlude');
        self::assertResponseStatusCodeSame(404);
        self::assertStringNotContainsString('/lineage-2/interlude', $this->sitemap());
        $this->admin('GET', '/api/v1/admin/seo/'.$id);
        self::assertSame('interlude', $this->data()['chronicle']);
        $this->admin('PUT', '/api/v1/admin/seo', ['page' => 'chronicle', 'game_id' => $this->gameId, 'chronicle' => 'interlude']);
        self::assertSame('unknown_chronicle', $this->errorCode());

        $this->changeChroniclesField('select', ['interlude'], false);
        $this->request('GET', self::CHRONICLES.'/interlude');
        self::assertResponseStatusCodeSame(404, 'The attribute is not a filter any more.');

        $this->changeChroniclesField('select', ['interlude']);
        self::assertSame('Текст', $this->page('interlude')['text']);
    }

    /**
     * @param string|list<string>  $chronicles
     * @param array<string, mixed> $placement
     *
     * @return array{server: int, placement: int}
     */
    private function placedServer(string $name, string|array $chronicles, int $likes = 0, array $placement = [], bool $active = true): array
    {
        $serverId = $this->server($name, $chronicles, $likes, $active);

        return ['server' => $serverId, 'placement' => $this->place($serverId, $this->groupId, $placement)];
    }

    /**
     * @param string|list<string> $chronicles
     */
    private function server(string $name, string|array $chronicles, int $likes = 0, bool $active = true): int
    {
        $this->admin('POST', '/api/v1/admin/servers', ['game_id' => $this->gameId, 'is_active' => $active] + $this->serverBody($name, $chronicles, $likes));
        self::assertResponseStatusCodeSame(201);

        return $this->intAt($this->data(), 'id');
    }

    /**
     * @param string|list<string> $chronicles
     *
     * @return array<string, mixed>
     */
    private function serverBody(string $name, string|array $chronicles, int $likes): array
    {
        return [
            'template_id' => $this->templateId,
            'name' => $name,
            'url' => 'https://example.com',
            'likes_count' => $likes,
            'attributes' => [['key' => 'rates', 'value' => ['ru' => 'x1']], ['key' => 'chronicles', 'value' => $chronicles]],
        ];
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function place(int $serverId, int $groupId, array $overrides = []): int
    {
        $this->admin('POST', '/api/v1/admin/placements', $this->placementBody($serverId, $groupId, $overrides));
        self::assertResponseStatusCodeSame(201);

        return $this->intAt($this->data(), 'id');
    }

    /**
     * @param list<string> $codes
     */
    private function changeChroniclesField(string $type, array $codes, bool $filterable = true): void
    {
        $this->admin('PUT', '/api/v1/admin/attribute-templates/'.$this->templateId, [
            'name' => 'Lineage 2',
            'fields' => [
                ['key' => 'rates', 'type' => 'text', 'label' => ['ru' => 'Рейты'], 'required' => true],
                [
                    'key' => 'chronicles',
                    'type' => $type,
                    'label' => ['ru' => 'Хроники'],
                    'filterable' => $filterable,
                    'options' => array_map(static fn (string $code): array => ['value' => $code, 'label' => ['ru' => $code]], $codes),
                ],
            ],
        ]);
        self::assertResponseIsSuccessful();
    }

    /**
     * @param array<string, mixed> $fields
     *
     * @return array<mixed>
     */
    private function saveSeo(string $chronicle, array $fields): array
    {
        $this->admin('PUT', '/api/v1/admin/seo', ['page' => 'chronicle', 'game_id' => $this->gameId, 'chronicle' => $chronicle] + $fields);
        self::assertResponseIsSuccessful();

        return $this->data();
    }

    /**
     * @return list<mixed>
     */
    private function serverNames(string $chronicle): array
    {
        $this->request('GET', self::SERVERS.$chronicle);
        self::assertResponseIsSuccessful();

        return array_column($this->data(), 'name');
    }

    /**
     * @return list<array{mixed, mixed}>
     */
    private function listedChronicles(): array
    {
        $this->request('GET', self::CHRONICLES);
        self::assertResponseIsSuccessful();
        $listed = [];

        foreach ($this->data() as $chronicle) {
            self::assertIsArray($chronicle);
            $listed[] = [$chronicle['code'], $chronicle['servers_count']];
        }

        return $listed;
    }

    /**
     * @return array<mixed>
     */
    private function page(string $chronicle, string $language = 'ru'): array
    {
        $this->request('GET', self::CHRONICLES.'/'.$chronicle, headers: ['Accept-Language' => $language]);
        self::assertResponseIsSuccessful();

        return $this->data();
    }

    /**
     * @return array<mixed>
     */
    private function seo(string $chronicle, string $language = 'ru'): array
    {
        $this->request('GET', self::SEO.$chronicle, headers: ['Accept-Language' => $language]);
        self::assertResponseIsSuccessful();

        return $this->data();
    }

    private function setServerChange(int $serverId, string $date): void
    {
        $this->connection()->executeStatement('UPDATE servers SET updated_at = ? WHERE id = ?', [$date.' 00:00:00', $serverId]);
    }

    private function clearCache(): void
    {
        static::getContainer()->get('app.tagged_cache')->clear();
    }

    /**
     * lastmod of the Russian game and chronicle pages in the sitemap; the cache is cleared first.
     *
     * @phpstan-impure
     *
     * @return array<string, string> path => date
     */
    private function sitemapDates(): array
    {
        $this->clearCache();
        preg_match_all('#<loc>https://example\.com/ru(/games/[^<]+)</loc>\n    <lastmod>([0-9-]+)</lastmod>#', $this->sitemap(), $matches, \PREG_SET_ORDER);
        $dates = [];

        foreach ($matches as [, $path, $date]) {
            $dates[$path] = $date;
        }

        return $dates;
    }

    /**
     * @return array<mixed>
     */
    private function gameSeo(): array
    {
        $this->request('GET', '/api/v1/seo?page=game&slug=lineage-2');
        self::assertResponseIsSuccessful();

        return $this->data();
    }

    private function sitemap(): string
    {
        $this->request('GET', '/api/v1/seo/sitemap.xml');
        self::assertResponseIsSuccessful();

        return (string) $this->client->getResponse()->getContent();
    }

    /**
     * Some changes do not alter every cached response, so the game is changed directly in the database:
     * the new name and date become visible only after the cache is reset. The date is in the future, otherwise
     * the later change of the visible servers would hide it in the game lastmod (T-124).
     */
    private function changeGameBehindCache(): void
    {
        $this->sitemap();
        $this->connection()->executeStatement(
            "UPDATE games SET name = '{\"ru\": \"Changed\"}', updated_at = '2101-02-03 00:00:00' WHERE id = ?",
            [$this->gameId],
        );
        self::assertStringNotContainsString('<lastmod>2101-02-03</lastmod>', $this->sitemap(), 'The sitemap is cached.');
        self::assertStringNotContainsString('Changed', $this->stringAt($this->seo('interlude'), 'meta_description'), 'SEO is cached.');
        self::assertStringNotContainsString('Changed', json_encode($this->page('interlude'), \JSON_THROW_ON_ERROR), 'The page is cached.');
    }

    private function assertCacheWasReset(): void
    {
        self::assertStringContainsString('<lastmod>2101-02-03</lastmod>', $this->sitemap());
        self::assertStringContainsString('Changed', json_encode($this->page('interlude'), \JSON_THROW_ON_ERROR));
    }

    private function date(string $modifier): string
    {
        return (new \DateTimeImmutable($modifier))->format(\DATE_ATOM);
    }
}
