<?php

declare(strict_types=1);

namespace App\Tests\Functional\Seo;

use App\Catalog\Domain\Model\CatalogDay;
use App\Tests\Functional\Catalog\CatalogAdminTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * T-122: Lineage 2 rate group pages and the openings page.
 */
final class LandingPagesTest extends CatalogAdminTestCase
{
    use ClockSensitiveTrait;

    private const array RATES = ['x1', 'x2', 'x10', 'x11', 'x100', 'x101', 'x1k', 'x9999', 'x10k', 'gve'];

    private int $gameId;
    private int $templateId;
    private int $groupId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->request('PUT', '/api/v1/admin/settings', [
            'site_name' => ['ru' => 'Топ серверов', 'en' => 'Server Top'],
            'site_url' => 'https://example.com',
        ], $this->administratorToken());
        self::assertResponseIsSuccessful();

        $this->gameId = $this->createGame();
        $this->templateId = $this->landingTemplate($this->gameId);
        $this->groupId = $this->createGroup($this->gameId);
    }

    public function testServerIsInTheGroupOfItsRateOnly(): void
    {
        foreach (self::RATES as $rate) {
            $this->placedServer('Rate '.$rate, $rate);
        }
        $this->server('Without placement', 'x1');

        self::assertSame(
            [['x1', 'Лоурейт x1', 1], ['x2-x10', 'Рейты x2–x10', 2], ['x11-x100', 'Рейты x11–x100', 2], ['x101-x9999', 'Хай-рейт x101–x9999', 3], ['x10k-plus', 'Сверхвысокие рейты x10k+', 1]],
            $this->listedGroups(),
        );
        self::assertSame(['Rate x1'], $this->groupServerNames('x1'));
        self::assertEqualsCanonicalizing(['Rate x2', 'Rate x10'], $this->groupServerNames('x2-x10'));
        self::assertEqualsCanonicalizing(['Rate x11', 'Rate x100'], $this->groupServerNames('x11-x100'));
        self::assertEqualsCanonicalizing(['Rate x101', 'Rate x1k', 'Rate x9999'], $this->groupServerNames('x101-x9999'));
        self::assertSame(['Rate x10k'], $this->groupServerNames('x10k-plus'));

        self::assertSame(['Low Rate x1', 'Rates x2–x10', 'Rates x11–x100', 'High Rate x101–x9999', 'Super High Rate x10k+'], array_column($this->listedGroups('en'), 1));

        $this->request('GET', '/api/v1/games/lineage-2/servers?rates=gve');
        self::assertSame(['Rate gve'], array_column($this->data(), 'name'), 'The catalog filter keeps exact values.');
        $this->request('GET', '/api/v1/games/lineage-2/servers?rates=x1');
        self::assertSame(['Rate x1'], array_column($this->data(), 'name'));
    }

    /**
     * T-160: each option of the "rates" filter names the group page its servers are on, by the same rule.
     */
    public function testRatesFilterOptionsCarryTheirGroup(): void
    {
        foreach (self::RATES as $rate) {
            $this->placedServer('Rate '.$rate, $rate);
        }

        $expected = [
            ['x1', 'x1'],
            ['x2', 'x2-x10'],
            ['x10', 'x2-x10'],
            ['x11', 'x11-x100'],
            ['x100', 'x11-x100'],
            ['x101', 'x101-x9999'],
            ['x1k', 'x101-x9999'],
            ['x9999', 'x101-x9999'],
            ['x10k', 'x10k-plus'],
            ['gve', null],
        ];

        foreach (['ru', 'en'] as $language) {
            $this->request('GET', '/api/v1/games/lineage-2/filters', headers: ['Accept-Language' => $language]);
            self::assertResponseIsSuccessful();
            self::assertSame(['rates'], array_column($this->data(), 'key'), 'One chronicle is not a filter.');
            self::assertSame($expected, $this->optionGroups('rates'), $language);
        }

        foreach ($expected as [$value, $group]) {
            if (null !== $group) {
                self::assertContains('Rate '.$value, $this->groupServerNames($group), 'The option leads to the page with its servers.');
            }
        }
    }

    /**
     * T-160: without rate group pages the "rates" filter has no groups, other filters never have them.
     */
    public function testFilterOptionsWithoutRateGroupPagesHaveNoGroup(): void
    {
        $otherId = $this->createGame('cs2');
        $this->admin('POST', '/api/v1/admin/attribute-templates', ['game_id' => $otherId] + $this->templateBody([
            ['value' => 'interlude', 'label' => ['ru' => 'Interlude']],
            ['value' => 'high-five', 'label' => ['ru' => 'High Five']],
        ]));
        self::assertResponseStatusCodeSame(201);
        $templateId = $this->intAt($this->data(), 'id');
        $groupId = $this->createGroup($otherId);

        foreach ([['x1', 'interlude'], ['x11', 'high-five'], ['x10k', 'interlude']] as [$rate, $chronicle]) {
            $this->admin('POST', '/api/v1/admin/servers', [
                'game_id' => $otherId,
                'is_active' => true,
                'template_id' => $templateId,
                'name' => 'Other '.$rate,
                'url' => 'https://example.com',
                'likes_count' => 0,
                'opening_date' => null,
                'opening_time' => null,
                'attributes' => [['key' => 'rates', 'value' => $rate], ['key' => 'chronicles', 'value' => $chronicle]],
            ]);
            self::assertResponseStatusCodeSame(201, (string) $this->client->getResponse()->getContent());
            $this->admin('POST', '/api/v1/admin/placements', $this->placementBody($this->intAt($this->data(), 'id'), $groupId));
            self::assertResponseStatusCodeSame(201);
        }

        $this->request('GET', '/api/v1/games/cs2/filters');
        self::assertResponseIsSuccessful();
        self::assertEqualsCanonicalizing(['rates', 'chronicles'], array_column($this->data(), 'key'));
        self::assertSame([['x1', null], ['x11', null], ['x10k', null]], $this->optionGroups('rates'), 'The game has no rate group pages.');
        self::assertSame([['interlude', null], ['high-five', null]], $this->optionGroups('chronicles'), 'Not the rates filter.');
    }

    public function testServerWithSeveralRatesIsInEachGroupOnce(): void
    {
        $this->changeRatesField('multi_select');
        $this->placedServer('Both', ['x1', 'x2', 'x10']);

        self::assertSame([['x1', 1], ['x2-x10', 1], ['x11-x100', 0], ['x101-x9999', 0], ['x10k-plus', 0]], array_map(static fn (array $group): array => [$group[0], $group[2]], $this->listedGroups()));
        self::assertSame(['Both'], $this->groupServerNames('x2-x10'));
    }

    public function testGroupServersByLikesThirtyPerPage(): void
    {
        $this->placedServer('Premium', 'x1', 1, ['type' => 'premium', 'position' => 1]);
        $this->placedServer('Equal older', 'x1', 50);
        $this->placedServer('Equal newer', 'x1', 50);
        $this->placedServer('Leader', 'x1', 100);
        $this->placedServer('Inactive', 'x1', 500, [], false);

        self::assertSame(['Leader', 'Equal newer', 'Equal older', 'Premium'], $this->groupServerNames('x1'));

        for ($i = 0; $i < 27; ++$i) {
            $this->placedServer('Filler '.$i, 'x1', 2);
        }

        $this->request('GET', '/api/v1/games/lineage-2/rates/x1/servers?per_page=5&rates=x2');
        self::assertResponseIsSuccessful();
        self::assertCount(30, $this->data());
        self::assertSame(['page' => 1, 'per_page' => 30, 'total' => 31], $this->json()['meta']);

        $this->request('GET', '/api/v1/games/lineage-2/rates/x1/servers?page=2');
        self::assertSame(['Premium'], array_column($this->data(), 'name'));

        foreach (['/rates/x1/servers?page=3', '/rates/x2-x10/servers?page=2'] as $path) {
            $this->request('GET', '/api/v1/games/lineage-2'.$path);
            self::assertResponseStatusCodeSame(404, $path);
            self::assertSame('not_found', $this->errorCode());
        }

        $this->request('GET', '/api/v1/games/lineage-2/rates/x2-x10/servers');
        self::assertResponseIsSuccessful();
        self::assertSame([], $this->data(), 'The first page of an empty group exists.');

        foreach (['0', '100001', 'abc'] as $page) {
            $this->request('GET', '/api/v1/games/lineage-2/rates/x1/servers?page='.$page);
            self::assertResponseStatusCodeSame(422, $page);
            self::assertSame('validation_failed', $this->errorCode());
        }
    }

    public function testLikedFlagOfTheCurrentUser(): void
    {
        $liked = $this->placedServer('Liked', 'x1', 0, [], true, $this->date(0))['server'];
        $this->placedServer('Other', 'x1', 0, [], true, $this->date(0));
        $token = $this->userToken('player@example.com');
        $this->request('POST', '/api/v1/servers/'.$liked.'/like', token: $token);
        self::assertResponseIsSuccessful();

        $this->request('GET', '/api/v1/games/lineage-2/rates/x1/servers', token: $token);
        self::assertSame([['Liked', true], ['Other', false]], $this->pick($this->data(), 'name', 'liked'));

        $this->request('GET', '/api/v1/games/lineage-2/new-servers', token: $token);
        self::assertEqualsCanonicalizing([['Liked', true], ['Other', false]], $this->pick($this->sections()[0]['servers'] ?? null, 'name', 'liked'));

        $this->request('GET', '/api/v1/games/lineage-2/new-servers');
        self::assertSame([[false], [false]], $this->pick($this->sections()[0]['servers'] ?? null, 'liked'));
    }

    public function testRateGroupPageAndItsSeo(): void
    {
        $this->placedServer('Scryde', 'x1');

        $this->request('GET', '/api/v1/games/lineage-2/rates/x1', headers: ['Accept-Language' => 'ru']);
        self::assertResponseIsSuccessful();
        self::assertSame([
            'game' => ['id' => $this->gameId, 'slug' => 'lineage-2', 'name' => 'Lineage 2', 'logo_url' => null],
            'code' => 'x1',
            'name' => 'Лоурейт x1',
            'servers_count' => 1,
            'text_title' => null,
            'text' => null,
        ], $this->data(), 'The text is never generated.');

        $defaults = $this->defaults('rates/x1');
        $alternates = [
            ['hreflang' => 'ru', 'url' => 'https://example.com/ru/games/lineage-2/rates/x1'],
            ['hreflang' => 'en', 'url' => 'https://example.com/en/games/lineage-2/rates/x1'],
            ['hreflang' => 'x-default', 'url' => 'https://example.com/ru/games/lineage-2/rates/x1'],
        ];
        self::assertSame([
            'meta_title' => $defaults['ru']['title'],
            'meta_description' => $defaults['ru']['description'],
            'meta_keywords' => null,
            'h1' => $defaults['ru']['h1'],
            'canonical_url' => 'https://example.com/ru/games/lineage-2/rates/x1',
            'robots' => 'index,follow',
            'og_title' => $defaults['ru']['title'],
            'og_description' => $defaults['ru']['description'],
            'og_image_url' => null,
            'og_image_width' => null,
            'og_image_height' => null,
            'site_name' => 'Топ серверов',
            'og_locale' => 'ru_RU',
            'og_locale_alternates' => ['en_US'],
            'alternates' => $alternates,
        ], $this->rateSeo('x1'));

        $english = $this->rateSeo('x1', 1, 'en');
        self::assertSame([$defaults['en']['title'], $defaults['en']['description'], $defaults['en']['h1'], 'https://example.com/en/games/lineage-2/rates/x1', $alternates], [$english['meta_title'], $english['meta_description'], $english['h1'], $english['canonical_url'], $english['alternates']]);

        $second = $this->rateSeo('x1', 2);
        self::assertSame($defaults['ru']['title'].' — страница 2', $second['meta_title']);
        self::assertSame($defaults['ru']['title'].' — страница 2', $second['og_title']);
        self::assertSame($defaults['ru']['h1'], $second['h1']);
        self::assertSame('https://example.com/ru/games/lineage-2/rates/x1?page=2', $second['canonical_url']);
        self::assertSame([[], []], [$second['alternates'], $second['og_locale_alternates']]);
        self::assertSame('Low Rate x1 Lineage 2 Servers — Top L2 by Likes — page 3', $this->rateSeo('x1', 3, 'en')['meta_title']);

        $this->saveSeo(['page' => 'rate_group', 'rate_group' => 'x1', 'meta_title' => ['ru' => 'Ручной'], 'canonical_url' => 'https://example.com/manual', 'robots' => 'noindex,nofollow', 'text_title' => ['ru' => 'Заголовок'], 'text' => ['ru' => 'Текст', 'en' => 'Text']]);
        $manual = $this->rateSeo('x1');
        self::assertSame(['Ручной', $defaults['ru']['description'], $defaults['ru']['h1'], 'https://example.com/manual', 'noindex,nofollow'], [$manual['meta_title'], $manual['meta_description'], $manual['h1'], $manual['canonical_url'], $manual['robots']]);
        self::assertSame('Ручной', $this->rateSeo('x1', 1, 'en')['meta_title'], 'Like other pages, a manual value without a translation falls back to the main language.');
        self::assertSame('https://example.com/ru/games/lineage-2/rates/x1?page=2', $this->rateSeo('x1', 2)['canonical_url'], 'A manual canonical is for the first page only.');

        $this->request('GET', '/api/v1/games/lineage-2/rates/x1', headers: ['Accept-Language' => 'en']);
        self::assertSame(['Low Rate x1', 'Заголовок', 'Text'], [$this->data()['name'], $this->data()['text_title'], $this->data()['text']]);
    }

    public function testEmptyPagesAreNotIndexedAndNotInSitemap(): void
    {
        $this->saveSeo(['page' => 'rate_group', 'rate_group' => 'x2-x10', 'robots' => 'index,follow']);
        $this->saveSeo(['page' => 'new_servers', 'robots' => 'index,follow']);
        $server = $this->placedServer('Old', 'x1', 0, [], true, $this->date(-8));

        self::assertSame('noindex,follow', $this->rateSeo('x2-x10')['robots']);
        self::assertSame('noindex,follow', $this->newServersSeo()['robots'], 'A server opened 8 days ago is not on the page.');
        $this->request('GET', '/api/v1/games/lineage-2/new-servers');
        self::assertSame(0, $this->data()['servers_count']);
        self::assertSame([['today', []], ['next_7_days', []], ['later', []], ['recently_opened', []]], $this->pick($this->sections(), 'code', 'servers'));

        $sitemap = $this->sitemap();
        self::assertStringContainsString('<loc>https://example.com/ru/games/lineage-2/rates/x1</loc>', $sitemap);
        self::assertStringContainsString('<loc>https://example.com/en/games/lineage-2/rates/x1</loc>', $sitemap);
        self::assertStringNotContainsString('/rates/x2-x10', $sitemap);
        self::assertStringNotContainsString('/new-servers', $sitemap);
        self::assertStringNotContainsString('?page=', $sitemap);

        $this->admin('PUT', '/api/v1/admin/servers/'.$server['server'], $this->serverBody('Old', 'x10', 0, $this->date(20)));
        self::assertResponseIsSuccessful();

        self::assertSame('index,follow', $this->rateSeo('x2-x10')['robots']);
        self::assertSame('index,follow', $this->newServersSeo()['robots'], 'An empty "today" section does not make the page empty.');
        $sitemap = $this->sitemap();
        self::assertStringNotContainsString('/rates/x1<', $sitemap);
        self::assertMatchesRegularExpression('#<loc>https://example\.com/en/games/lineage-2/new-servers</loc>\n    <lastmod>[0-9-]+</lastmod>\n    <xhtml:link rel="alternate" hreflang="ru" href="https://example\.com/ru/games/lineage-2/new-servers"/>\n    <xhtml:link rel="alternate" hreflang="en" href="https://example\.com/en/games/lineage-2/new-servers"/>\n    <xhtml:link rel="alternate" hreflang="x-default" href="https://example\.com/ru/games/lineage-2/new-servers"/>#', $sitemap);
        self::assertStringContainsString('<loc>https://example.com/ru/games/lineage-2/rates/x2-x10</loc>', $sitemap);
    }

    public function testOpeningSections(): void
    {
        $this->placedServer('Today no time', 'x1', 0, [], true, $this->date(0));
        $this->placedServer('Today 10:00', 'x1', 0, [], true, $this->date(0), '10:00');
        $this->placedServer('Today 09:00', 'x1', 0, [], true, $this->date(0), '09:00');
        $this->placedServer('Plus 7', 'gve', 0, [], true, $this->date(7));
        $this->placedServer('Plus 1 older', 'x1', 0, [], true, $this->date(1));
        $this->placedServer('Plus 1 newer', 'x1', 0, [], true, $this->date(1));
        $this->placedServer('Plus 30', 'x1', 0, ['type' => 'premium', 'position' => 1], true, $this->date(30));
        $this->placedServer('Plus 8', 'x1', 0, [], true, $this->date(8));
        $this->placedServer('Minus 7', 'x1', 0, [], true, $this->date(-7));
        $this->placedServer('Minus 1 no time', 'x1', 0, [], true, $this->date(-1));
        $this->placedServer('Minus 1 12:00', 'x1', 0, [], true, $this->date(-1), '12:00');
        $this->placedServer('Minus 1 08:00', 'x1', 0, [], true, $this->date(-1), '08:00');
        $this->placedServer('Minus 8', 'x1', 0, [], true, $this->date(-8));
        $this->placedServer('No date', 'x1');
        $this->placedServer('Inactive', 'x1', 0, [], false, $this->date(0));
        $this->server('Without placement', 'x1', 0, true, $this->date(0));

        $this->request('GET', '/api/v1/games/lineage-2/new-servers');
        self::assertResponseIsSuccessful();
        $page = $this->data();

        self::assertSame(CatalogDay::date(new \DateTimeImmutable())->format('Y-m-d'), $page['today']);
        self::assertSame(12, $page['servers_count']);
        self::assertSame([
            ['today', ['Today 09:00', 'Today 10:00', 'Today no time']],
            ['next_7_days', ['Plus 1 newer', 'Plus 1 older', 'Plus 7']],
            ['later', ['Plus 8', 'Plus 30']],
            ['recently_opened', ['Minus 1 12:00', 'Minus 1 08:00', 'Minus 1 no time', 'Minus 7']],
        ], array_map(fn (array $section): array => [$section['code'], array_column($this->items($section['servers'] ?? null), 'name')], $this->items($page['sections'] ?? null)));
        self::assertSame([null, null], [$page['text_title'], $page['text']]);
        self::assertSame(['id' => $this->gameId, 'slug' => 'lineage-2', 'name' => 'Lineage 2', 'logo_url' => null], $page['game']);

        $this->request('GET', '/api/v1/games/lineage-2/landing-pages');
        self::assertSame(['servers_count' => 12], $this->data()['new_servers']);

        $this->saveSeo(['page' => 'new_servers', 'text_title' => ['ru' => 'Как устроен список'], 'text' => ['ru' => 'Текст']]);
        $this->request('GET', '/api/v1/games/lineage-2/new-servers?page=2&rates=x1');
        self::assertSame(['Как устроен список', 'Текст', 12], [$this->data()['text_title'], $this->data()['text'], $this->data()['servers_count']]);
    }

    public function testDayChangesAtMoscowMidnight(): void
    {
        $today = CatalogDay::date(new \DateTimeImmutable());
        $midnight = CatalogDay::nextStart(new \DateTimeImmutable());
        $this->placedServer('Opens today', 'x1', 0, [], true, $today->format('Y-m-d'));
        $this->placedServer('Opens tomorrow', 'x1', 0, [], true, $today->modify('+1 day')->format('Y-m-d'));

        self::mockTime($midnight->modify('-1 minute'));
        self::assertSame([['Opens today'], ['Opens tomorrow'], []], $this->openingNames());

        static::getContainer()->get('app.tagged_cache')->clear();
        self::mockTime($midnight->modify('+1 minute'));
        self::assertSame([['Opens tomorrow'], [], ['Opens today']], $this->openingNames());

        $this->request('GET', '/api/v1/games/lineage-2/new-servers');
        self::assertSame($today->modify('+1 day')->format('Y-m-d'), $this->data()['today']);
    }

    public function testOpeningsPageSeo(): void
    {
        $this->placedServer('Scryde', 'x1', 0, [], true, $this->date(3));
        $defaults = $this->defaults('new-servers');

        $seo = $this->newServersSeo();
        self::assertSame(
            [$defaults['ru']['title'], $defaults['ru']['description'], $defaults['ru']['h1'], 'https://example.com/ru/games/lineage-2/new-servers', 'index,follow'],
            [$seo['meta_title'], $seo['meta_description'], $seo['h1'], $seo['canonical_url'], $seo['robots']],
        );
        self::assertSame([
            ['hreflang' => 'ru', 'url' => 'https://example.com/ru/games/lineage-2/new-servers'],
            ['hreflang' => 'en', 'url' => 'https://example.com/en/games/lineage-2/new-servers'],
            ['hreflang' => 'x-default', 'url' => 'https://example.com/ru/games/lineage-2/new-servers'],
        ], $seo['alternates']);
        self::assertSame($defaults['en']['title'], $this->newServersSeo('en')['meta_title']);

        $this->request('GET', '/api/v1/seo?page=new_servers&slug=lineage-2&list_page=2', headers: ['Accept-Language' => 'ru']);
        self::assertSame('https://example.com/ru/games/lineage-2/new-servers', $this->data()['canonical_url'], 'The openings page has no list pages.');
    }

    public function testPagesOfOtherGamesAndUnknownGroupsAreNotFound(): void
    {
        $this->placedServer('Scryde', 'x1');
        $other = $this->createGame('cs2');
        $this->landingTemplate($other);
        $inactive = $this->createGame('inactive');
        $this->admin('PUT', '/api/v1/admin/games/'.$inactive, ['slug' => 'inactive', 'name' => ['ru' => 'Inactive'], 'is_active' => false]);
        self::assertResponseIsSuccessful();

        $uris = [];

        foreach (['x5', 'x2-x9', 'abc', 'X1', 'x1-', 'rates'] as $code) {
            $uris[] = '/api/v1/games/lineage-2/rates/'.$code;
            $uris[] = '/api/v1/games/lineage-2/rates/'.$code.'/servers';
            $uris[] = '/api/v1/seo?page=rate_group&slug=lineage-2&rate_group='.$code;
        }

        foreach (['cs2', 'inactive', 'missing', 'Lineage-2'] as $slug) {
            $uris[] = '/api/v1/games/'.$slug.'/rates/x1';
            $uris[] = '/api/v1/games/'.$slug.'/rates/x1/servers';
            $uris[] = '/api/v1/games/'.$slug.'/new-servers';
            $uris[] = '/api/v1/seo?page=rate_group&slug='.$slug.'&rate_group=x1';
            $uris[] = '/api/v1/seo?page=new_servers&slug='.$slug;
        }

        array_push($uris, '/api/v1/games/lineage-2/rates', '/api/v1/seo?page=rate_group&slug=lineage-2', '/api/v1/seo?page=new_servers', '/api/v1/games/missing/landing-pages', '/api/v1/games/inactive/landing-pages');

        foreach ($uris as $uri) {
            $this->request('GET', $uri);
            self::assertResponseStatusCodeSame(404, $uri);
            self::assertSame('not_found', $this->errorCode(), $uri);
        }

        $this->request('GET', '/api/v1/games/cs2/landing-pages');
        self::assertResponseIsSuccessful();
        self::assertSame(['rate_groups' => [], 'new_servers' => null], $this->data());

        $this->admin('PUT', '/api/v1/admin/games/'.$this->gameId, ['slug' => 'lineage-2', 'name' => ['ru' => 'Lineage 2'], 'is_active' => false]);
        self::assertResponseIsSuccessful();

        foreach (['/api/v1/games/lineage-2/rates/x1', '/api/v1/games/lineage-2/new-servers', '/api/v1/seo?page=rate_group&slug=lineage-2&rate_group=x1'] as $uri) {
            $this->request('GET', $uri);
            self::assertResponseStatusCodeSame(404, 'Disabled game: '.$uri);
        }
    }

    public function testSeoOfTheNewPagesInTheAdminPanel(): void
    {
        $this->admin('PUT', '/api/v1/admin/seo', ['page' => 'rate_group', 'game_id' => $this->gameId, 'rate_group' => 'x10k-plus', 'h1' => ['ru' => 'H1'], 'text' => ['ru' => 'Текст']]);
        self::assertResponseIsSuccessful();
        $saved = $this->data();
        self::assertSame(['rate_group', $this->gameId, null, 'x10k-plus', ['ru' => 'H1'], ['ru' => 'Текст']], [$saved['page'], $saved['game_id'], $saved['chronicle'], $saved['rate_group'], $saved['h1'], $saved['text']]);

        $this->admin('PUT', '/api/v1/admin/seo', ['page' => 'new_servers', 'game_id' => $this->gameId, 'text_title' => ['ru' => 'Заголовок']]);
        self::assertResponseIsSuccessful();
        self::assertNull($this->data()['rate_group']);

        $this->admin('GET', '/api/v1/admin/seo?page_type=rate_group');
        self::assertSame(['x10k-plus'], array_column($this->data(), 'rate_group'));
        $this->admin('GET', '/api/v1/admin/seo?page_type=new_servers');
        self::assertCount(1, $this->data());

        $other = $this->createGame('cs2');
        $failures = [
            'invalid_seo_page' => [
                ['page' => 'rate_group', 'game_id' => $other, 'rate_group' => 'x1'],
                ['page' => 'new_servers', 'game_id' => $other],
                ['page' => 'rate_group', 'rate_group' => 'x1'],
                ['page' => 'new_servers'],
                ['page' => 'rate_group', 'game_id' => $this->gameId],
                ['page' => 'new_servers', 'game_id' => $this->gameId, 'rate_group' => 'x1'],
                ['page' => 'game', 'game_id' => $this->gameId, 'rate_group' => 'x1'],
                ['page' => 'new_servers', 'game_id' => $this->gameId, 'chronicle' => 'interlude'],
                ['page' => 'game', 'game_id' => $this->gameId, 'text' => ['ru' => 'Текст']],
            ],
            'unknown_rate_group' => [
                ['page' => 'rate_group', 'game_id' => $this->gameId, 'rate_group' => 'x5'],
            ],
            'validation_failed' => [
                ['page' => 'rate_group', 'game_id' => $this->gameId, 'rate_group' => 'X1'],
                ['page' => 'rate_group', 'game_id' => $this->gameId, 'rate_group' => str_repeat('x', 17)],
            ],
        ];

        foreach ($failures as $code => $bodies) {
            foreach ($bodies as $body) {
                $this->admin('PUT', '/api/v1/admin/seo', $body);
                self::assertResponseStatusCodeSame(422, json_encode($body, \JSON_THROW_ON_ERROR));
                self::assertSame($code, $this->errorCode(), json_encode($body, \JSON_THROW_ON_ERROR));
            }
        }

        $this->request('PUT', '/api/v1/admin/seo', ['page' => 'new_servers', 'game_id' => $this->gameId]);
        self::assertResponseStatusCodeSame(401);
        $this->request('PUT', '/api/v1/admin/seo', ['page' => 'new_servers', 'game_id' => $this->gameId], $this->userToken('player@example.com'));
        self::assertResponseStatusCodeSame(401);
    }

    public function testRatesAndNewServersCannotBeChronicleCodes(): void
    {
        foreach (['rates', 'new-servers'] as $code) {
            $this->admin('PUT', '/api/v1/admin/attribute-templates/'.$this->templateId, $this->templateBody([['value' => 'interlude', 'label' => ['ru' => 'Interlude']], ['value' => $code, 'label' => ['ru' => $code]]]));
            self::assertResponseStatusCodeSame(422, $code);
            self::assertSame('reserved_chronicle_code', $this->errorCode());
            self::assertSame(['fields[1].options[1].value'], $this->violationFields());

            $this->admin('POST', '/api/v1/admin/attribute-templates', ['game_id' => $this->gameId] + $this->templateBody([['value' => $code, 'label' => ['ru' => $code]]]));
            self::assertResponseStatusCodeSame(422, $code);
        }

        $body = $this->templateBody([['value' => 'interlude', 'label' => ['ru' => 'Interlude']], ['value' => 'rates-plus', 'label' => ['ru' => 'Rates+']]]);
        $body['fields'][] = ['key' => 'modes', 'type' => 'select', 'label' => ['ru' => 'Режимы'], 'options' => [['value' => 'rates', 'label' => ['ru' => 'Рейты']]]];
        $this->admin('PUT', '/api/v1/admin/attribute-templates/'.$this->templateId, $body);
        self::assertResponseIsSuccessful();
    }

    /**
     * @param string|list<string>  $rates
     * @param array<string, mixed> $placement
     *
     * @return array{server: int, placement: int}
     */
    private function placedServer(string $name, string|array $rates, int $likes = 0, array $placement = [], bool $active = true, ?string $openingDate = null, ?string $openingTime = null): array
    {
        $serverId = $this->server($name, $rates, $likes, $active, $openingDate, $openingTime);
        $this->admin('POST', '/api/v1/admin/placements', $this->placementBody($serverId, $this->groupId, $placement));
        self::assertResponseStatusCodeSame(201);

        return ['server' => $serverId, 'placement' => $this->intAt($this->data(), 'id')];
    }

    /**
     * A date without time is possible only for servers saved before the opening time existed: it is cleared in the database.
     *
     * @param string|list<string> $rates
     */
    private function server(string $name, string|array $rates, int $likes = 0, bool $active = true, ?string $openingDate = null, ?string $openingTime = null): int
    {
        $this->admin('POST', '/api/v1/admin/servers', ['game_id' => $this->gameId, 'is_active' => $active] + $this->serverBody($name, $rates, $likes, $openingDate, $openingTime));
        self::assertResponseStatusCodeSame(201, (string) $this->client->getResponse()->getContent());
        $id = $this->intAt($this->data(), 'id');

        if (null !== $openingDate && null === $openingTime) {
            $this->connection()->executeStatement('UPDATE servers SET opening_time = NULL WHERE id = ?', [$id]);
        }

        return $id;
    }

    /**
     * @param string|list<string> $rates
     *
     * @return array<string, mixed>
     */
    private function serverBody(string $name, string|array $rates, int $likes, ?string $openingDate = null, ?string $openingTime = null): array
    {
        return [
            'template_id' => $this->templateId,
            'name' => $name,
            'url' => 'https://example.com',
            'likes_count' => $likes,
            'opening_date' => $openingDate,
            'opening_time' => null === $openingDate ? null : $openingTime ?? '00:00',
            'attributes' => [['key' => 'rates', 'value' => $rates], ['key' => 'chronicles', 'value' => 'interlude']],
        ];
    }

    /**
     * Template as in Lineage 2 on dev: rates is a filterable select.
     */
    private function landingTemplate(int $gameId): int
    {
        $this->admin('POST', '/api/v1/admin/attribute-templates', ['game_id' => $gameId] + $this->templateBody([['value' => 'interlude', 'label' => ['ru' => 'Interlude']]]));
        self::assertResponseStatusCodeSame(201);

        return $this->intAt($this->data(), 'id');
    }

    /**
     * @param list<array{value: string, label: array<string, string>}> $chronicles
     *
     * @return array{name: string, fields: list<array<string, mixed>>}
     */
    private function templateBody(array $chronicles, string $ratesType = 'select'): array
    {
        return [
            'name' => 'Lineage 2',
            'fields' => [
                [
                    'key' => 'rates',
                    'type' => $ratesType,
                    'label' => ['ru' => 'Рейты'],
                    'filterable' => true,
                    'options' => array_map(static fn (string $rate): array => ['value' => $rate, 'label' => ['ru' => $rate]], self::RATES),
                ],
                ['key' => 'chronicles', 'type' => 'select', 'label' => ['ru' => 'Хроники'], 'filterable' => true, 'options' => $chronicles],
            ],
        ];
    }

    private function changeRatesField(string $type): void
    {
        $this->admin('PUT', '/api/v1/admin/attribute-templates/'.$this->templateId, $this->templateBody([['value' => 'interlude', 'label' => ['ru' => 'Interlude']]], $type));
        self::assertResponseIsSuccessful();
    }

    /**
     * @param array<string, mixed> $body
     */
    private function saveSeo(array $body): void
    {
        $this->admin('PUT', '/api/v1/admin/seo', ['game_id' => $this->gameId] + $body);
        self::assertResponseIsSuccessful((string) $this->client->getResponse()->getContent());
    }

    /**
     * @return list<list<mixed>> code, name, servers count
     */
    private function listedGroups(string $language = 'ru'): array
    {
        $this->request('GET', '/api/v1/games/lineage-2/landing-pages', headers: ['Accept-Language' => $language]);
        self::assertResponseIsSuccessful();

        return $this->pick($this->data()['rate_groups'] ?? null, 'code', 'name', 'servers_count');
    }

    /**
     * @return list<array<mixed>>
     */
    private function items(mixed $list): array
    {
        self::assertIsArray($list);
        $items = [];

        foreach ($list as $item) {
            self::assertIsArray($item);
            $items[] = $item;
        }

        return $items;
    }

    /**
     * Values of the keys of every item.
     *
     * @return list<list<mixed>>
     */
    private function pick(mixed $list, string ...$keys): array
    {
        return array_map(static fn (array $item): array => array_map(static fn (string $key): mixed => $item[$key] ?? null, array_values($keys)), $this->items($list));
    }

    /**
     * Value and rate_group of each option of a filter in the last /filters response.
     *
     * @return list<list<mixed>>
     */
    private function optionGroups(string $key): array
    {
        foreach ($this->items($this->data()) as $filter) {
            if ($key === ($filter['key'] ?? null)) {
                return $this->pick($filter['options'] ?? null, 'value', 'rate_group');
            }
        }

        self::fail('No filter '.$key);
    }

    /**
     * Sections of the last openings page response.
     *
     * @return list<array<mixed>>
     */
    private function sections(): array
    {
        return $this->items($this->data()['sections'] ?? null);
    }

    /**
     * @return list<mixed>
     */
    private function groupServerNames(string $code): array
    {
        $this->request('GET', '/api/v1/games/lineage-2/rates/'.$code.'/servers');
        self::assertResponseIsSuccessful();

        return array_column($this->data(), 'name');
    }

    /**
     * Names in the sections today, next_7_days and recently_opened.
     *
     * @return list<list<mixed>>
     */
    private function openingNames(): array
    {
        $this->request('GET', '/api/v1/games/lineage-2/new-servers');
        self::assertResponseIsSuccessful();
        $names = [];

        foreach ($this->sections() as $section) {
            if ('later' !== $section['code']) {
                $names[] = array_column($this->items($section['servers'] ?? null), 'name');
            }
        }

        return $names;
    }

    /**
     * @return array<mixed>
     */
    private function rateSeo(string $code, int $listPage = 1, string $language = 'ru'): array
    {
        $this->request('GET', '/api/v1/seo?page=rate_group&slug=lineage-2&rate_group='.$code.'&list_page='.$listPage, headers: ['Accept-Language' => $language]);
        self::assertResponseIsSuccessful();

        return $this->data();
    }

    /**
     * @return array<mixed>
     */
    private function newServersSeo(string $language = 'ru'): array
    {
        $this->request('GET', '/api/v1/seo?page=new_servers&slug=lineage-2', headers: ['Accept-Language' => $language]);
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
     * Texts of the shipped data file.
     *
     * @return array{ru: array<string, string>, en: array<string, string>}
     */
    private function defaults(string $page): array
    {
        $file = static::getContainer()->getParameter('app.landing_pages_seo_file');
        $data = json_decode((string) file_get_contents($file), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);
        $texts = ['ru' => [], 'en' => []];

        $pageTexts = $this->items([$data[$page] ?? null])[0];

        foreach (array_keys($texts) as $language) {
            foreach ($this->items([$pageTexts[$language] ?? null])[0] as $field => $text) {
                self::assertIsString($text);
                $texts[$language][(string) $field] = $text;
            }
        }

        return $texts;
    }

    /**
     * The Moscow date some days from today.
     */
    private function date(int $days): string
    {
        return CatalogDay::date(new \DateTimeImmutable())->modify(\sprintf('%+d days', $days))->format('Y-m-d');
    }
}
