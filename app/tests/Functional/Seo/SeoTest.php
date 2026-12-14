<?php

declare(strict_types=1);

namespace App\Tests\Functional\Seo;

use App\Tests\Functional\Catalog\CatalogAdminTestCase;

final class SeoTest extends CatalogAdminTestCase
{
    private const string CLEAN_PARAM_WITHOUT_FILTERS = "Clean-param: search&sort&order&utm_source&utm_medium&utm_campaign&utm_term&utm_content /ru/games/\n"
        ."Clean-param: search&sort&order&utm_source&utm_medium&utm_campaign&utm_term&utm_content /en/games/\n";

    private string $administrator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->administrator = $this->administratorToken();
    }

    public function testGeneratedSeoUsesSettingsAndPageData(): void
    {
        $this->configureSite();
        $this->withVisibleServer($this->createGame());

        $this->request('GET', '/api/v1/seo?page=game&slug=lineage-2', headers: ['Accept-Language' => 'en']);
        self::assertResponseIsSuccessful();
        $seo = $this->data();
        self::assertSame('Lineage 2 — Server Top', $seo['meta_title']);
        self::assertSame('Best servers', $seo['meta_description']);
        self::assertSame('Lineage 2', $seo['h1']);
        self::assertSame('https://example.com/en/games/lineage-2', $seo['canonical_url']);
        self::assertSame('index,follow', $seo['robots']);
        self::assertSame($seo['meta_title'], $seo['og_title']);
        self::assertSame([
            ['hreflang' => 'ru', 'url' => 'https://example.com/ru/games/lineage-2'],
            ['hreflang' => 'en', 'url' => 'https://example.com/en/games/lineage-2'],
            ['hreflang' => 'x-default', 'url' => 'https://example.com/ru/games/lineage-2'],
        ], $seo['alternates']);

        $this->request('GET', '/api/v1/seo?page=home', headers: ['Accept-Language' => 'ru']);
        self::assertSame('Каталог серверов', $this->data()['meta_title']);
        self::assertSame('Топ серверов', $this->data()['h1']);
        self::assertSame('https://example.com/ru', $this->data()['canonical_url']);
    }

    public function testManualSeoOverridesGeneratedValues(): void
    {
        $this->configureSite();
        $gameId = $this->createGame();
        $this->request('GET', '/api/v1/seo?page=game&slug=lineage-2', headers: ['Accept-Language' => 'ru']);

        $this->admin('PUT', '/api/v1/admin/seo', [
            'page' => 'game',
            'game_id' => $gameId,
            'meta_title' => ['ru' => 'Серверы Lineage 2', 'en' => 'Lineage 2 servers'],
            'robots' => 'noindex,follow',
        ]);
        self::assertResponseIsSuccessful();
        $entryId = $this->intAt($this->data(), 'id');

        $this->request('GET', '/api/v1/seo?page=game&slug=lineage-2', headers: ['Accept-Language' => 'ru']);
        self::assertSame('Серверы Lineage 2', $this->data()['meta_title'], 'Cache was reset.');
        self::assertSame('noindex,follow', $this->data()['robots']);
        self::assertSame('Lineage 2', $this->data()['h1'], 'Fields without manual value stay generated.');

        $this->admin('PUT', '/api/v1/admin/seo', ['page' => 'game', 'game_id' => $gameId, 'h1' => ['ru' => 'Заголовок']]);
        self::assertSame($entryId, $this->data()['id'], 'One entry per page.');

        $this->admin('PUT', '/api/v1/admin/seo', ['page' => 'home', 'game_id' => $gameId]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('invalid_seo_page', $this->errorCode());

        $this->admin('PUT', '/api/v1/admin/seo', ['page' => 'news', 'robots' => 'all']);
        self::assertResponseStatusCodeSame(422);

        $this->admin('DELETE', '/api/v1/admin/seo/'.$entryId);
        self::assertResponseStatusCodeSame(204);
        $this->request('GET', '/api/v1/seo?page=game&slug=lineage-2', headers: ['Accept-Language' => 'ru']);
        self::assertSame('Lineage 2 — Топ серверов', $this->data()['meta_title']);
    }

    public function testNewsItemSeoIsGeneratedFromNews(): void
    {
        $this->configureSite();
        $id = $this->createNews(['title' => ['ru' => 'Итоги осады', 'en' => 'Siege results'], 'short_description' => ['ru' => 'Кратко', 'en' => 'Short']]);
        $withoutDescription = $this->createNews(['short_description' => ['ru' => 'Кратко']]);
        $draft = $this->createNews(['status' => 'draft']);

        $this->request('GET', '/api/v1/seo?page=news_item&id='.$id, headers: ['Accept-Language' => 'en']);
        self::assertResponseIsSuccessful();
        self::assertSame([
            'meta_title' => 'Siege results — Game Server News',
            'meta_description' => 'Short. Text',
            'meta_keywords' => 'Siege results, game server news',
            'h1' => 'Siege results',
            'canonical_url' => 'https://example.com/en/news/'.$id,
            'robots' => 'index,follow',
            'og_title' => 'Siege results — Game Server News',
            'og_description' => 'Short. Text',
            'og_image_url' => null,
            'og_image_width' => null,
            'og_image_height' => null,
            'site_name' => 'Server Top',
            'og_locale' => 'en_US',
            'og_locale_alternates' => ['ru_RU'],
            'alternates' => [
                ['hreflang' => 'ru', 'url' => 'https://example.com/ru/news/'.$id],
                ['hreflang' => 'en', 'url' => 'https://example.com/en/news/'.$id],
                ['hreflang' => 'x-default', 'url' => 'https://example.com/ru/news/'.$id],
            ],
        ], $this->data());

        $this->request('GET', '/api/v1/seo?page=news_item&id='.$withoutDescription, headers: ['Accept-Language' => 'en']);
        self::assertSame('Text', $this->data()['meta_description'], 'Neither the Russian text nor the default description is used.');

        $this->admin('PUT', '/api/v1/admin/news/'.$id, ['title' => ['ru' => 'Другая'], 'content' => ['ru' => 'Текст'], 'status' => 'published']);
        self::assertResponseIsSuccessful();
        $this->request('GET', '/api/v1/seo?page=news_item&id='.$id, headers: ['Accept-Language' => 'en']);
        self::assertSame('Другая — новости игровых серверов', $this->data()['meta_title'], 'Cache was reset.');

        foreach (['&id='.$draft, '&id=999999', ''] as $query) {
            $this->request('GET', '/api/v1/seo?page=news_item'.$query);
            self::assertResponseStatusCodeSame(404);
        }

        foreach (['0', '2147483648'] as $invalidId) {
            $this->request('GET', '/api/v1/seo?page=news_item&id='.$invalidId);
            self::assertResponseStatusCodeSame(422);
        }

        $this->admin('PUT', '/api/v1/admin/seo', ['page' => 'news_item']);
        self::assertResponseStatusCodeSame(422, 'Manual SEO of a single news is set in the news.');
    }

    public function testSiteNameAndOpenGraphLocales(): void
    {
        $this->configureSite();
        $this->createGame();

        foreach (['home', 'news', 'game&slug=lineage-2'] as $page) {
            $this->request('GET', '/api/v1/seo?page='.$page, headers: ['Accept-Language' => 'ru']);
            self::assertSame(['Топ серверов', 'ru_RU', ['en_US']], [$this->data()['site_name'], $this->data()['og_locale'], $this->data()['og_locale_alternates']], $page);

            $this->request('GET', '/api/v1/seo?page='.$page, headers: ['Accept-Language' => 'en']);
            self::assertSame(['Server Top', 'en_US', ['ru_RU']], [$this->data()['site_name'], $this->data()['og_locale'], $this->data()['og_locale_alternates']], $page);
        }

        $untranslated = $this->createNews(['title' => ['ru' => 'Только русский'], 'content' => ['ru' => 'Текст']]);
        $this->request('GET', '/api/v1/seo?page=news_item&id='.$untranslated, headers: ['Accept-Language' => 'en']);
        self::assertSame(['en_US', ['ru_RU']], [$this->data()['og_locale'], $this->data()['og_locale_alternates']]);
        $this->request('GET', '/api/v1/seo?page=news_item&id='.$untranslated, headers: ['Accept-Language' => 'ru']);
        self::assertSame(['ru_RU', []], [$this->data()['og_locale'], $this->data()['og_locale_alternates']], 'No English page to point to.');

        $this->request('PUT', '/api/v1/admin/settings', ['site_name' => ['ru' => 'Только русское']], $this->administrator);
        self::assertResponseIsSuccessful();
        $this->request('GET', '/api/v1/seo?page=home', headers: ['Accept-Language' => 'en']);
        self::assertSame('Только русское', $this->data()['site_name'], 'Falls back to the main language.');
        self::assertSame([], $this->data()['og_locale_alternates'], 'No site URL, no alternates.');

        $this->request('PUT', '/api/v1/admin/settings', ['site_name' => null], $this->administrator);
        self::assertResponseIsSuccessful();
        $this->request('GET', '/api/v1/seo?page=home', headers: ['Accept-Language' => 'en']);
        self::assertNull($this->data()['site_name']);
    }

    public function testSiteWideImageIsUsedWhenPageHasNoImage(): void
    {
        $siteImage = $this->createMediaFile('image/png', 1200, 630);
        $logo = $this->createMediaFile('image/png', 256, 256);
        $pageImage = $this->createMediaFile('image/jpeg', 800, 420);
        $siteImageUrl = $this->mediaUrl($siteImage);
        $pageImageUrl = $this->mediaUrl($pageImage);
        $this->configureSite();
        $this->admin('POST', '/api/v1/admin/games', ['slug' => 'with-logo', 'name' => ['ru' => 'С логотипом'], 'logo_id' => $logo]);
        self::assertResponseStatusCodeSame(201);
        $this->createGame();
        $news = $this->createNews([]);
        $newsWithImage = $this->createNews(['image_id' => $pageImage]);
        $pagesWithoutImage = ['home', 'news', 'game&slug=lineage-2', 'game&slug=with-logo', 'news_item&id='.$news];

        foreach ($pagesWithoutImage as $page) {
            $this->request('GET', '/api/v1/seo?page='.$page);
            self::assertNull($this->data()['og_image_url'], $page);
        }

        $this->configureSite($siteImage);

        $expected = [
            'home' => [$siteImageUrl, 1200, 630],
            'news' => [$siteImageUrl, 1200, 630],
            'game&slug=lineage-2' => [$siteImageUrl, 1200, 630],
            // T-124: the game logo is a small square and never becomes the Open Graph image.
            'game&slug=with-logo' => [$siteImageUrl, 1200, 630],
            'news_item&id='.$news => [$siteImageUrl, 1200, 630],
            'news_item&id='.$newsWithImage => [$pageImageUrl, 800, 420],
        ];

        foreach ($expected as $page => $image) {
            foreach (['ru', 'en'] as $language) {
                $this->request('GET', '/api/v1/seo?page='.$page, headers: ['Accept-Language' => $language]);
                self::assertSame($image, [$this->data()['og_image_url'], $this->data()['og_image_width'], $this->data()['og_image_height']], $page.' '.$language.': cache was reset.');
            }
        }

        $this->admin('PUT', '/api/v1/admin/seo', ['page' => 'home', 'og_image_id' => $pageImage]);
        self::assertResponseIsSuccessful();
        $this->request('GET', '/api/v1/seo?page=home');
        self::assertSame($pageImageUrl, $this->data()['og_image_url'], 'Own image of the page wins.');

        $this->configureSite();

        foreach (array_slice($pagesWithoutImage, 1) as $page) {
            $this->request('GET', '/api/v1/seo?page='.$page);
            self::assertSame([null, null, null], [$this->data()['og_image_url'], $this->data()['og_image_width'], $this->data()['og_image_height']], $page);
        }
    }

    public function testNewsSeoIsGeneratedFromStoredText(): void
    {
        $plain = $this->createNews(['title' => ['ru' => 'Итоги осады'], 'content' => ['ru' => "R&D \"x\": 1 < 2\nвторая строка"]]);
        self::assertSame(
            ['Итоги осады — новости игровых серверов', 'R&D "x": 1 < 2 вторая строка', 'Итоги осады, новости игровых серверов'],
            $this->newsSeo($plain, 'ru'),
        );

        $html = $this->createNews(['title' => ['ru' => 'Итоги осады'], 'content' => ['ru' => '<script>void 0</script><h2>Замок</h2><p onclick="void 0">R&amp;D = 1</p>']]);
        self::assertSame('Замок. R&D = 1', $this->newsSeo($html, 'ru')[1]);
    }

    public function testManualNewsSeoWinsInItsLanguageOnly(): void
    {
        $news = [
            'title' => ['ru' => 'Итоги осады', 'en' => 'Siege results'],
            'content' => ['ru' => '<img src="a.webp">', 'en' => '<img src="a.webp">'],
            'status' => 'published',
        ];
        $generatedRu = ['Итоги осады — новости игровых серверов', 'Итоги осады. Подробности — в новостях каталога игровых серверов.', 'Итоги осады, новости игровых серверов'];
        $generatedEn = ['Siege results — Game Server News', 'Siege results. Read the full story in the game server catalog news.', 'Siege results, game server news'];
        $id = $this->createNews($news);
        self::assertSame($generatedRu, $this->newsSeo($id, 'ru'));
        self::assertSame($generatedEn, $this->newsSeo($id, 'en'));

        $longTitle = str_repeat('я', 255);
        $this->admin('PUT', '/api/v1/admin/news/'.$id, [
            ...$news,
            'meta_title' => ['ru' => $longTitle],
            'meta_description' => ['en' => '<script>alert("1")</script>'],
            'meta_keywords' => ['ru' => 'осада', 'en' => 'siege'],
        ]);
        self::assertResponseIsSuccessful();
        self::assertSame([$longTitle, $generatedRu[1], 'осада'], $this->newsSeo($id, 'ru'), 'Manual values are visible at once and not shortened.');
        self::assertSame('Итоги осады', $this->data()['h1']);
        self::assertSame([$generatedEn[0], '<script>alert("1")</script>', 'siege'], $this->newsSeo($id, 'en'));

        $this->admin('PUT', '/api/v1/admin/news/'.$id, [...$news, 'meta_title' => ['ru' => ' '], 'meta_description' => null, 'meta_keywords' => ['ru' => '', 'en' => 'siege']]);
        self::assertResponseIsSuccessful();
        self::assertSame($generatedRu, $this->newsSeo($id, 'ru'), 'Cleared fields are generated again at once.');
        self::assertSame([$generatedEn[0], $generatedEn[1], 'siege'], $this->newsSeo($id, 'en'));
    }

    public function testNewsSeoWithoutTranslationIsGeneratedInRussian(): void
    {
        $image = '<img src="a.webp">';
        $generated = ['Итоги осады — новости игровых серверов', 'Итоги осады. Подробности — в новостях каталога игровых серверов.', 'Итоги осады, новости игровых серверов'];

        self::assertSame($generated, $this->newsSeo($this->createNews(['title' => ['ru' => 'Итоги осады'], 'content' => ['ru' => $image]]), 'en'));

        $partlyTranslated = $this->createNews([
            'title' => ['ru' => 'Итоги осады', 'en' => 'Siege results'],
            'content' => ['ru' => $image],
            'meta_title' => ['ru' => 'Ручной', 'en' => 'Manual'],
            'meta_keywords' => ['ru' => 'ручные'],
        ]);
        self::assertSame(['Manual', $generated[1], $generated[2]], $this->newsSeo($partlyTranslated, 'en'), 'Manual Russian values are not shown on the English page.');
    }

    public function testSitemapListsPublishedNews(): void
    {
        $this->configureSite();
        $published = $this->createNews([]);
        $draft = $this->createNews(['status' => 'draft']);
        $scheduled = $this->createNews(['published_at' => (new \DateTimeImmutable('+1 day'))->format(\DATE_ATOM)]);

        $this->request('GET', '/api/v1/seo/sitemap.xml');
        self::assertResponseIsSuccessful();
        $xml = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('<loc>https://example.com/ru/news/'.$published.'</loc>', $xml);
        self::assertStringContainsString('<loc>https://example.com/en/news/'.$published.'</loc>', $xml);
        self::assertStringContainsString('hreflang="x-default" href="https://example.com/ru/news/'.$published.'"', $xml);
        self::assertStringContainsString('<lastmod>', $xml);
        self::assertStringNotContainsString('/news/'.$draft.'<', $xml);
        self::assertStringNotContainsString('/news/'.$scheduled.'<', $xml);

        $added = $this->createNews([]);
        $this->request('GET', '/api/v1/seo/sitemap.xml');
        self::assertStringContainsString('/ru/news/'.$added.'</loc>', (string) $this->client->getResponse()->getContent(), 'Cache was reset.');
    }

    public function testUntranslatedNewsIsLeftOutOfEnglishHreflangAndSitemap(): void
    {
        $this->configureSite();
        $translated = $this->createNews([]);
        $untranslated = $this->createNews(['title' => ['ru' => 'Итоги осады', 'en' => 'Siege results'], 'content' => ['ru' => 'Текст']]);
        $onlyContent = $this->createNews(['title' => ['ru' => 'Итоги осады'], 'content' => ['ru' => 'Текст', 'en' => 'Text']]);

        foreach ([$untranslated, $onlyContent] as $id) {
            foreach (['ru', 'en'] as $language) {
                $this->request('GET', '/api/v1/seo?page=news_item&id='.$id, headers: ['Accept-Language' => $language]);
                $seo = $this->data();
                self::assertSame('https://example.com/ru/news/'.$id, $seo['canonical_url'], $language);
                self::assertSame([
                    ['hreflang' => 'ru', 'url' => 'https://example.com/ru/news/'.$id],
                    ['hreflang' => 'x-default', 'url' => 'https://example.com/ru/news/'.$id],
                ], $seo['alternates'], $language);
            }
        }

        $this->request('GET', '/api/v1/seo?page=news_item&id='.$translated, headers: ['Accept-Language' => 'en']);
        self::assertSame('https://example.com/en/news/'.$translated, $this->data()['canonical_url']);
        self::assertSame(['ru', 'en', 'x-default'], $this->hreflangs());

        $xml = $this->sitemap();
        self::assertStringContainsString('<loc>https://example.com/ru/news/'.$untranslated.'</loc>', $xml);
        self::assertStringNotContainsString('/en/news/'.$untranslated.'<', $xml);
        self::assertStringNotContainsString('/en/news/'.$untranslated.'"', $xml);
        self::assertStringNotContainsString('/en/news/'.$onlyContent.'<', $xml);
        self::assertStringContainsString('<loc>https://example.com/en/news/'.$translated.'</loc>', $xml);
        self::assertStringContainsString('hreflang="en" href="https://example.com/en/news/'.$translated.'"', $xml);
    }

    public function testAddingAndRemovingTranslationChangesSeoAndSitemapAtOnce(): void
    {
        $this->configureSite();
        $russian = ['title' => ['ru' => 'Итоги осады'], 'content' => ['ru' => 'Текст'], 'status' => 'published'];
        $id = $this->createNews($russian);
        $url = '/api/v1/seo?page=news_item&id='.$id;

        $this->request('GET', $url, headers: ['Accept-Language' => 'en']);
        self::assertSame('https://example.com/ru/news/'.$id, $this->data()['canonical_url']);
        self::assertStringNotContainsString('/en/news/'.$id.'<', $this->sitemap());

        $this->admin('PUT', '/api/v1/admin/news/'.$id, [...$russian, 'title' => ['ru' => 'Итоги осады', 'en' => 'Siege results'], 'content' => ['ru' => 'Текст', 'en' => 'Text']]);
        self::assertResponseIsSuccessful();
        $this->request('GET', $url, headers: ['Accept-Language' => 'en']);
        self::assertSame('https://example.com/en/news/'.$id, $this->data()['canonical_url']);
        self::assertSame(['ru', 'en', 'x-default'], $this->hreflangs());
        self::assertStringContainsString('<loc>https://example.com/en/news/'.$id.'</loc>', $this->sitemap());

        $this->admin('PUT', '/api/v1/admin/news/'.$id, $russian);
        self::assertResponseIsSuccessful();
        $this->request('GET', $url, headers: ['Accept-Language' => 'en']);
        self::assertSame('https://example.com/ru/news/'.$id, $this->data()['canonical_url']);
        self::assertSame(['ru', 'x-default'], $this->hreflangs());
        self::assertStringNotContainsString('/en/news/'.$id.'<', $this->sitemap());
    }

    public function testStaticPageSeoIsGeneratedFromThePage(): void
    {
        $this->configureSite();
        $this->createPage('about', ['ru' => 'О проекте', 'en' => 'About'], ['ru' => '<p>Демо-страница о проекте.</p><script>alert(1)</script>', 'en' => 'Demo about page.']);

        $this->request('GET', '/api/v1/seo?page=page&slug=about', headers: ['Accept-Language' => 'ru']);
        self::assertResponseIsSuccessful();
        $seo = $this->data();
        self::assertSame('О проекте — Топ серверов', $seo['meta_title']);
        self::assertSame('О проекте. Демо-страница о проекте.', $seo['meta_description']);
        self::assertNull($seo['meta_keywords']);
        self::assertSame('О проекте', $seo['h1']);
        self::assertSame('https://example.com/ru/pages/about', $seo['canonical_url']);
        self::assertSame('index,follow', $seo['robots']);
        self::assertSame([$seo['meta_title'], $seo['meta_description']], [$seo['og_title'], $seo['og_description']]);
        self::assertSame('ru_RU', $seo['og_locale']);
        self::assertSame(['en_US'], $seo['og_locale_alternates']);
        self::assertSame(['ru', 'en', 'x-default'], $this->hreflangs());

        $this->request('GET', '/api/v1/seo?page=page&slug=about', headers: ['Accept-Language' => 'en']);
        $seo = $this->data();
        self::assertSame('About. Demo about page.', $seo['meta_description']);
        self::assertSame('About', $seo['h1']);
        self::assertSame('https://example.com/en/pages/about', $seo['canonical_url']);
        self::assertSame('en_US', $seo['og_locale']);
        self::assertSame(['ru_RU'], $seo['og_locale_alternates']);
    }

    public function testStaticPageDescriptionRules(): void
    {
        $this->createPage('empty', ['ru' => 'Пусто', 'en' => 'Empty'], ['ru' => '<p> </p>', 'en' => '<br>']);
        $this->createPage('long', ['ru' => 'Длинная'], ['ru' => '<p>'.str_repeat('слово ', 60).'&amp; &lt;b&gt;</p>']);

        $this->request('GET', '/api/v1/seo?page=page&slug=empty', headers: ['Accept-Language' => 'ru']);
        self::assertSame('Пусто. Информация на сайте каталога игровых серверов.', $this->data()['meta_description']);
        self::assertNull($this->data()['canonical_url'], 'Site URL is not configured.');
        self::assertSame([], $this->data()['alternates']);

        $this->request('GET', '/api/v1/seo?page=page&slug=empty', headers: ['Accept-Language' => 'en']);
        self::assertSame('Empty. Information on the game server catalog website.', $this->data()['meta_description']);

        $this->request('GET', '/api/v1/seo?page=page&slug=long', headers: ['Accept-Language' => 'ru']);
        $description = $this->data()['meta_description'];
        self::assertIsString($description);
        self::assertLessThanOrEqual(160, mb_strlen($description));
        self::assertStringEndsWith('…', $description);
        self::assertDoesNotMatchRegularExpression('/[<>\n]|  /', $description);
    }

    public function testStaticPageWithoutTranslationPointsToMainLanguage(): void
    {
        $this->configureSite();
        $this->createPage('rules', ['ru' => 'Правила', 'en' => 'Rules'], ['ru' => 'Текст правил.']);

        $this->request('GET', '/api/v1/seo?page=page&slug=rules', headers: ['Accept-Language' => 'en']);
        self::assertResponseIsSuccessful();
        $seo = $this->data();
        self::assertSame('https://example.com/ru/pages/rules', $seo['canonical_url']);
        self::assertSame('index,follow', $seo['robots']);
        self::assertSame('en_US', $seo['og_locale']);
        self::assertStringStartsWith('Правила', $this->str($seo['meta_title']));
        self::assertSame([
            ['hreflang' => 'ru', 'url' => 'https://example.com/ru/pages/rules'],
            ['hreflang' => 'x-default', 'url' => 'https://example.com/ru/pages/rules'],
        ], $seo['alternates']);
    }

    public function testStaticPageSeoErrors(): void
    {
        $this->configureSite();
        $this->createPage('draft-page', ['ru' => 'Черновик'], ['ru' => 'Текст'], 'draft');

        foreach (['missing', 'draft-page', 'Upper', 'a_b', 'a:b', 'a%2Fb', 'a%20b', str_repeat('a', 100)] as $slug) {
            $this->request('GET', '/api/v1/seo?page=page&slug='.$slug);
            self::assertResponseStatusCodeSame(404, $slug);
        }

        $this->request('GET', '/api/v1/seo?page=page&slug='.str_repeat('a', 101));
        self::assertResponseStatusCodeSame(422);

        $this->request('GET', '/api/v1/seo?page=page');
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('slug', (string) $this->client->getResponse()->getContent());

        $this->request('GET', '/api/v1/seo?page=other&slug=about');
        self::assertResponseStatusCodeSame(422);

        $this->admin('PUT', '/api/v1/admin/seo', ['page' => 'page']);
        self::assertResponseStatusCodeSame(422);
    }

    public function testStaticPageChangesResetSeoAndSitemap(): void
    {
        $this->configureSite();
        $id = $this->createPage('about', ['ru' => 'О проекте'], ['ru' => 'Старый текст'], 'draft');
        self::assertStringNotContainsString('/pages/about', $this->sitemap());

        $this->admin('PUT', '/api/v1/admin/pages/'.$id, ['slug' => 'about', 'title' => ['ru' => 'О проекте'], 'content' => ['ru' => 'Старый текст'], 'status' => 'published']);
        self::assertResponseIsSuccessful();
        $xml = $this->sitemap();
        self::assertStringContainsString('<loc>https://example.com/ru/pages/about</loc>', $xml);
        self::assertStringNotContainsString('/en/pages/about', $xml);
        self::assertStringContainsString('hreflang="x-default" href="https://example.com/ru/pages/about"', $xml);
        self::assertStringContainsString('<lastmod>'.(new \DateTimeImmutable())->format('Y-m-d').'</lastmod>', $xml);
        self::assertNotFalse(simplexml_load_string($xml));

        $this->request('GET', '/api/v1/seo?page=page&slug=about', headers: ['Accept-Language' => 'ru']);
        self::assertStringContainsString('Старый текст', $this->description());

        $this->admin('PUT', '/api/v1/admin/pages/'.$id, ['slug' => 'about', 'title' => ['ru' => 'О проекте', 'en' => 'About'], 'content' => ['ru' => 'Новый текст', 'en' => 'New text'], 'status' => 'published']);
        $this->request('GET', '/api/v1/seo?page=page&slug=about', headers: ['Accept-Language' => 'ru']);
        self::assertStringContainsString('Новый текст', $this->description());
        self::assertStringContainsString('<loc>https://example.com/en/pages/about</loc>', $this->sitemap());

        $this->admin('PUT', '/api/v1/admin/pages/'.$id, ['slug' => 'about', 'title' => ['ru' => 'О проекте'], 'content' => ['ru' => 'Новый текст'], 'status' => 'draft']);
        $this->request('GET', '/api/v1/seo?page=page&slug=about', headers: ['Accept-Language' => 'ru']);
        self::assertResponseStatusCodeSame(404);
        self::assertStringNotContainsString('/pages/about', $this->sitemap());

        $this->admin('PUT', '/api/v1/admin/pages/'.$id, ['slug' => 'about', 'title' => ['ru' => 'О проекте'], 'content' => ['ru' => 'Новый текст'], 'status' => 'published']);
        $this->admin('DELETE', '/api/v1/admin/pages/'.$id);
        $this->request('GET', '/api/v1/seo?page=page&slug=about', headers: ['Accept-Language' => 'ru']);
        self::assertResponseStatusCodeSame(404);
        self::assertStringNotContainsString('/pages/about', $this->sitemap());
    }

    public function testStaticPageSeoFollowsSiteSettings(): void
    {
        $this->configureSite();
        $this->createPage('about', ['ru' => 'О проекте'], ['ru' => 'Текст страницы о проекте']);

        $this->request('GET', '/api/v1/seo?page=page&slug=about', headers: ['Accept-Language' => 'ru']);
        self::assertSame('О проекте — Топ серверов', $this->data()['meta_title']);

        $this->request('PUT', '/api/v1/admin/settings', ['site_name' => ['ru' => 'Другой'], 'site_url' => 'https://other.example'], $this->administrator);
        self::assertResponseIsSuccessful();
        $this->request('GET', '/api/v1/seo?page=page&slug=about', headers: ['Accept-Language' => 'ru']);
        self::assertSame('О проекте — Другой', $this->data()['meta_title']);
        self::assertSame('https://other.example/ru/pages/about', $this->data()['canonical_url']);
    }

    public function testAdminListPaginatesAndFiltersByPageType(): void
    {
        $gameId = $this->createGame();
        $this->admin('PUT', '/api/v1/admin/seo', ['page' => 'home', 'robots' => 'noindex,follow']);
        self::assertResponseIsSuccessful();
        $this->admin('PUT', '/api/v1/admin/seo', ['page' => 'news', 'robots' => 'noindex,follow']);
        self::assertResponseIsSuccessful();
        $this->admin('PUT', '/api/v1/admin/seo', ['page' => 'game', 'game_id' => $gameId, 'robots' => 'noindex,follow']);
        self::assertResponseIsSuccessful();

        $this->admin('GET', '/api/v1/admin/seo?page=1&per_page=50');
        self::assertResponseIsSuccessful();
        self::assertCount(3, $this->data());
        self::assertSame(['page' => 1, 'per_page' => 50, 'total' => 3], $this->json()['meta']);

        $this->admin('GET', '/api/v1/admin/seo?page=2&per_page=2');
        self::assertResponseIsSuccessful();
        self::assertCount(1, $this->data());
        self::assertSame(['page' => 2, 'per_page' => 2, 'total' => 3], $this->json()['meta']);

        $this->admin('GET', '/api/v1/admin/seo?page_type=news&page=1&per_page=50');
        self::assertResponseIsSuccessful();
        self::assertCount(1, $this->data());
        self::assertSame('news', $this->first()['page']);
        self::assertSame(['page' => 1, 'per_page' => 50, 'total' => 1], $this->json()['meta']);

        $this->admin('GET', '/api/v1/admin/seo?page_type=news&page=2&per_page=1');
        self::assertResponseIsSuccessful();
        self::assertSame([], $this->data());
        self::assertSame(['page' => 2, 'per_page' => 1, 'total' => 1], $this->json()['meta'] ?? null);

        $this->admin('GET', '/api/v1/admin/seo?page_type=unknown');
        self::assertResponseStatusCodeSame(422);
        self::assertContains('page_type', $this->violationFields());
    }

    public function testUnknownPagesAreRejected(): void
    {
        $this->request('GET', '/api/v1/seo');
        self::assertResponseStatusCodeSame(422);

        $this->request('GET', '/api/v1/seo?page=game&slug=missing');
        self::assertResponseStatusCodeSame(404);
    }

    public function testGameSlugWithForbiddenCharactersIsNotFound(): void
    {
        $this->configureSite();
        $this->createGame();

        foreach (['a:b', 'a%2Fb', 'a%7Bb', 'missing'] as $slug) {
            $this->request('GET', '/api/v1/seo?page=game&slug='.$slug);
            self::assertResponseStatusCodeSame(404, $slug);
        }

        $this->request('GET', '/api/v1/seo?page=game&slug=lineage-2');
        self::assertResponseIsSuccessful();
        self::assertSame('Lineage 2', $this->data()['h1']);
    }

    public function testSlugIsIgnoredForPagesWithoutGame(): void
    {
        $this->configureSite();
        $this->createGame();

        foreach (['home', 'news'] as $page) {
            $this->request('GET', '/api/v1/seo?page='.$page);
            self::assertResponseIsSuccessful();
            $expected = $this->data();

            foreach (['a:b', 'a%2Fb', 'a%7Bb', 'abc', 'lineage-2'] as $slug) {
                $this->request('GET', \sprintf('/api/v1/seo?page=%s&slug=%s', $page, $slug));
                self::assertResponseIsSuccessful($page.' '.$slug);
                self::assertSame($expected, $this->data(), $page.' '.$slug);
            }
        }

        $this->request('GET', '/api/v1/seo?page=game&slug=a:b');
        self::assertResponseStatusCodeSame(404);

        $this->request('GET', '/api/v1/seo?page=game&slug=lineage-2');
        self::assertResponseIsSuccessful();
        self::assertSame('Lineage 2', $this->data()['h1']);
    }

    public function testSecondNewsListPageIsCanonicalToItself(): void
    {
        $this->configureSite();

        $this->request('GET', '/api/v1/seo?page=news', headers: ['Accept-Language' => 'en']);
        $first = $this->data();
        self::assertSame('https://example.com/en/news', $first['canonical_url']);
        self::assertSame(['ru', 'en', 'x-default'], $this->hreflangs());

        $this->request('GET', '/api/v1/seo?page=news&list_page=1', headers: ['Accept-Language' => 'en']);
        self::assertSame($first, $this->data());

        $this->admin('PUT', '/api/v1/admin/seo', [
            'page' => 'news',
            'meta_title' => ['ru' => 'Новости', 'en' => 'News'],
            'canonical_url' => 'https://example.com/manual',
        ]);
        self::assertResponseIsSuccessful();

        foreach ([['en', 'News — page 2', '/en/news?page=2'], ['ru', 'Новости — страница 2', '/ru/news?page=2']] as [$language, $title, $path]) {
            $this->request('GET', '/api/v1/seo?page=news&list_page=2', headers: ['Accept-Language' => $language]);
            self::assertResponseIsSuccessful();
            $second = $this->data();
            self::assertSame($title, $second['meta_title']);
            self::assertSame($title, $second['og_title']);
            self::assertSame('https://example.com'.$path, $second['canonical_url']);
            self::assertSame([], $second['alternates']);
            self::assertSame([], $second['og_locale_alternates']);
        }

        $this->request('GET', '/api/v1/seo?page=news', headers: ['Accept-Language' => 'en']);
        self::assertSame('News', $this->data()['meta_title']);
        self::assertSame('https://example.com/manual', $this->data()['canonical_url'], 'The first page is unchanged.');

        $this->request('GET', '/api/v1/seo?page=news&list_page=0');
        self::assertResponseStatusCodeSame(422);
    }

    public function testListPageIsIgnoredForPagesWithoutList(): void
    {
        $this->configureSite();
        $this->createGame();

        foreach (['home', 'game&slug=lineage-2'] as $page) {
            $this->request('GET', '/api/v1/seo?page='.$page);
            $expected = $this->data();
            $this->request('GET', '/api/v1/seo?list_page=3&page='.$page);
            self::assertSame($expected, $this->data(), $page);
        }
    }

    public function testSitemapAndRobots(): void
    {
        $this->request('GET', '/api/v1/seo/sitemap.xml');
        self::assertResponseStatusCodeSame(404, 'Site URL is not configured yet.');

        $this->request('GET', '/api/v1/seo/robots.txt');
        self::assertSame("User-agent: *\nAllow: /\nDisallow: /admin\nDisallow: /api/\n".self::CLEAN_PARAM_WITHOUT_FILTERS, $this->client->getResponse()->getContent());

        $this->configureSite();
        $this->withVisibleServer($this->createGame());
        $this->createGame('empty');
        $this->admin('POST', '/api/v1/admin/games', ['slug' => 'hidden', 'name' => ['ru' => 'Hidden'], 'is_active' => false]);

        $this->request('GET', '/api/v1/seo/sitemap.xml');
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/xml; charset=UTF-8');
        $xml = (string) $this->client->getResponse()->getContent();
        self::assertNotFalse(simplexml_load_string($xml));
        self::assertStringContainsString('<loc>https://example.com/ru</loc>', $xml);
        self::assertStringContainsString('<loc>https://example.com/en/news</loc>', $xml);
        self::assertStringContainsString('<loc>https://example.com/en/games/lineage-2</loc>', $xml);
        self::assertStringContainsString('hreflang="x-default" href="https://example.com/ru/games/lineage-2"', $xml);
        self::assertStringNotContainsString('hidden', $xml);
        self::assertStringNotContainsString('/games/empty', $xml, 'T-118: a game without servers, description and news is not indexed.');

        $this->request('GET', '/api/v1/seo/robots.txt');
        $robots = (string) $this->client->getResponse()->getContent();
        self::assertSame("User-agent: *\nAllow: /\nDisallow: /admin\nDisallow: /api/\n".self::CLEAN_PARAM_WITHOUT_FILTERS."\nSitemap: https://example.com/sitemap.xml\n", $robots);
        foreach (['/login', '/register', '/account'] as $path) {
            self::assertStringNotContainsString('Disallow: '.$path, $robots);
        }

        $this->request('PUT', '/api/v1/admin/settings', ['site_url' => 'https://example.com', 'robots_txt' => "User-agent: *\nDisallow: /"], $this->administrator);
        $this->request('GET', '/api/v1/seo/robots.txt');
        self::assertSame("User-agent: *\nDisallow: /", $this->client->getResponse()->getContent());
    }

    public function testCleanParamListsFiltersOfActiveGames(): void
    {
        $this->configureSite();
        $this->createTemplate($this->createGame());
        $cs2 = $this->createGame('cs2');
        $this->admin('POST', '/api/v1/admin/games', ['slug' => 'hidden', 'name' => ['ru' => 'Hidden'], 'is_active' => false]);
        $this->booleanTemplate($this->intAt($this->data(), 'id'), ['hidden_filter' => true]);
        $cs2Template = $this->booleanTemplate($cs2, ['mode' => true, 'country' => true, 'page' => true, 'ip' => false]);

        $params = 'search&sort&order&chronicles&country&mode&modes&utm_source&utm_medium&utm_campaign&utm_term&utm_content';
        self::assertSame(
            "Clean-param: $params /ru/games/\nClean-param: $params /en/games/\n",
            $this->cleanParamLines(),
            'Filters of active games only, each once, without the list page number and fields that are not filters.',
        );

        $this->admin('PUT', '/api/v1/admin/attribute-templates/'.$cs2Template, [
            'name' => 'Template',
            'fields' => [['key' => 'region', 'type' => 'boolean', 'label' => ['ru' => 'Регион'], 'filterable' => true]],
        ]);
        self::assertResponseIsSuccessful();
        self::assertStringStartsWith(
            'Clean-param: search&sort&order&chronicles&modes&region&utm_source&',
            $this->cleanParamLines(),
            'Cache was reset by the template change.',
        );

        $long = [];

        for ($i = 0; $i < 20; ++$i) {
            $long[\sprintf('f%02d_%s', $i, str_repeat('x', 60))] = true;
        }

        $this->booleanTemplate($cs2, $long);
        $lines = explode("\n", rtrim($this->cleanParamLines(), "\n"));
        self::assertGreaterThan(2, \count($lines));
        $byPath = [];

        foreach ($lines as $line) {
            self::assertLessThanOrEqual(500, \strlen($line), $line);
            self::assertMatchesRegularExpression('#^Clean-param: [a-z0-9_&]+ /(ru|en)/games/$#', $line);
            [, $lineParams, $path] = explode(' ', $line);
            $byPath[$path] = [...($byPath[$path] ?? []), ...explode('&', $lineParams)];
        }

        $expected = ['search', 'sort', 'order', 'chronicles', ...array_keys($long), 'modes', 'region', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content'];
        self::assertSame(['/ru/games/' => $expected, '/en/games/' => $expected], $byPath, 'A long list is split into lines without losing parameters.');
    }

    public function testAccountPagesHaveFixedNoindexSeo(): void
    {
        $this->request('GET', '/api/v1/seo?page=reset_password', headers: ['Accept-Language' => 'ru']);
        self::assertResponseIsSuccessful();
        self::assertSame('noindex,follow', $this->data()['robots']);
        self::assertNull($this->data()['canonical_url'], 'No canonical without the site URL.');
        self::assertSame([], $this->data()['alternates']);

        $this->configureSite($this->createMediaFile());

        $expected = [
            ['forgot_password', 'ru', 'Восстановление пароля', '/forgot-password', 'Топ серверов', 'ru_RU', 'en_US'],
            ['forgot_password', 'en', 'Password reset', '/forgot-password', 'Server Top', 'en_US', 'ru_RU'],
            ['reset_password', 'ru', 'Новый пароль', '/reset-password', 'Топ серверов', 'ru_RU', 'en_US'],
            ['reset_password', 'en', 'New password', '/reset-password', 'Server Top', 'en_US', 'ru_RU'],
        ];

        foreach ($expected as [$page, $language, $title, $path, $siteName, $ogLocale, $otherOgLocale]) {
            $this->request('GET', '/api/v1/seo?page='.$page.'&slug=x&id=1&list_page=2', headers: ['Accept-Language' => $language]);
            self::assertResponseIsSuccessful();
            $seo = $this->data();

            self::assertSame([
                'meta_title' => $title,
                'meta_description' => null,
                'meta_keywords' => null,
                'h1' => $title,
                'canonical_url' => 'https://example.com/'.$language.$path,
                'robots' => 'noindex,follow',
                'og_title' => null,
                'og_description' => null,
                'og_image_url' => null,
                'og_image_width' => null,
                'og_image_height' => null,
                'site_name' => $siteName,
                'og_locale' => $ogLocale,
                'og_locale_alternates' => [$otherOgLocale],
                'alternates' => [
                    ['hreflang' => 'ru', 'url' => 'https://example.com/ru'.$path],
                    ['hreflang' => 'en', 'url' => 'https://example.com/en'.$path],
                    ['hreflang' => 'x-default', 'url' => 'https://example.com/ru'.$path],
                ],
            ], $seo, $page.' '.$language);
        }
    }

    public function testAccountPagesStayOutOfSitemapRobotsAndSeoAdmin(): void
    {
        $this->configureSite();

        $xml = $this->sitemap();
        self::assertStringNotContainsString('password', $xml);

        $this->request('GET', '/api/v1/seo/robots.txt');
        self::assertStringNotContainsString('password', (string) $this->client->getResponse()->getContent());

        $this->request('PUT', '/api/v1/admin/seo', ['page' => 'reset_password', 'robots' => 'index,follow'], $this->administrator);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['page'], $this->violationFields());

        $this->request('GET', '/api/v1/admin/seo?page_type=forgot_password', token: $this->administrator);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['page_type'], $this->violationFields());
    }

    /**
     * @return list<mixed> meta title, description and keywords
     */
    private function newsSeo(int $id, string $language): array
    {
        $this->request('GET', '/api/v1/seo?page=news_item&id='.$id, headers: ['Accept-Language' => $language]);
        self::assertResponseIsSuccessful();
        $seo = $this->data();
        self::assertSame([$seo['meta_title'], $seo['meta_description']], [$seo['og_title'], $seo['og_description']]);

        return [$seo['meta_title'], $seo['meta_description'], $seo['meta_keywords']];
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function createNews(array $overrides): int
    {
        $this->admin('POST', '/api/v1/admin/news', array_replace([
            'title' => ['ru' => 'Новость', 'en' => 'News'],
            'content' => ['ru' => 'Текст', 'en' => 'Text'],
            'status' => 'published',
        ], $overrides));
        self::assertResponseStatusCodeSame(201);

        return $this->intAt($this->data(), 'id');
    }

    /**
     * @param array<string, string> $title
     * @param array<string, string> $content
     */
    private function createPage(string $slug, array $title, array $content, string $status = 'published'): int
    {
        $this->admin('POST', '/api/v1/admin/pages', ['slug' => $slug, 'title' => $title, 'content' => $content, 'status' => $status]);
        self::assertResponseStatusCodeSame(201);

        return $this->intAt($this->data(), 'id');
    }

    /**
     * T-118: a game page is indexed when the game has a visible server.
     */
    private function withVisibleServer(int $gameId): void
    {
        $this->admin('POST', '/api/v1/admin/placements', $this->placementBody($this->createServer($gameId), $this->createGroup($gameId)));
        self::assertResponseStatusCodeSame(201);
    }

    /**
     * @param array<string, bool> $fields boolean field key => filterable
     */
    private function booleanTemplate(int $gameId, array $fields): int
    {
        $definitions = [];

        foreach ($fields as $key => $filterable) {
            $definitions[] = ['key' => $key, 'type' => 'boolean', 'label' => ['ru' => $key], 'filterable' => $filterable];
        }

        $this->admin('POST', '/api/v1/admin/attribute-templates', ['game_id' => $gameId, 'name' => 'Template', 'fields' => $definitions]);
        self::assertResponseStatusCodeSame(201);

        return $this->intAt($this->data(), 'id');
    }

    private function cleanParamLines(): string
    {
        $this->request('GET', '/api/v1/seo/robots.txt');
        self::assertResponseIsSuccessful();
        $robots = (string) $this->client->getResponse()->getContent();
        self::assertStringStartsWith("User-agent: *\nAllow: /\nDisallow: /admin\nDisallow: /api/\nClean-param: ", $robots);
        self::assertStringEndsWith("\n\nSitemap: https://example.com/sitemap.xml\n", $robots);

        return implode('', array_map(
            static fn (string $line): string => $line."\n",
            array_values(array_filter(explode("\n", $robots), static fn (string $line): bool => str_starts_with($line, 'Clean-param: '))),
        ));
    }

    private function description(): string
    {
        return $this->str($this->data()['meta_description']);
    }

    private function str(mixed $value): string
    {
        self::assertIsString($value);

        return $value;
    }

    /**
     * @return list<mixed>
     */
    private function hreflangs(): array
    {
        $alternates = $this->data()['alternates'];
        self::assertIsArray($alternates);

        return array_column($alternates, 'hreflang');
    }

    private function sitemap(): string
    {
        $this->request('GET', '/api/v1/seo/sitemap.xml');
        self::assertResponseIsSuccessful();

        return (string) $this->client->getResponse()->getContent();
    }

    private function configureSite(?int $ogImageId = null): void
    {
        $this->request('PUT', '/api/v1/admin/settings', [
            'site_name' => ['ru' => 'Топ серверов', 'en' => 'Server Top'],
            'site_url' => 'https://example.com',
            'default_meta_title' => ['ru' => 'Каталог серверов'],
            'default_meta_description' => ['ru' => 'Лучшие серверы', 'en' => 'Best servers'],
            'og_image_id' => $ogImageId,
        ], $this->administrator);
        self::assertResponseIsSuccessful();
    }
}
