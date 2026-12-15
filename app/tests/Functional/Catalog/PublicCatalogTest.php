<?php

declare(strict_types=1);

namespace App\Tests\Functional\Catalog;

final class PublicCatalogTest extends CatalogAdminTestCase
{
    public function testGamesListShowsActiveGamesInRequestLanguage(): void
    {
        $this->admin('POST', '/api/v1/admin/games', ['slug' => 'minecraft', 'name' => ['ru' => 'Майнкрафт'], 'position' => 2]);
        $this->admin('POST', '/api/v1/admin/games', ['slug' => 'lineage-2', 'name' => ['ru' => 'Линейдж 2', 'en' => 'Lineage 2'], 'position' => 1]);
        $this->admin('POST', '/api/v1/admin/games', ['slug' => 'cs2', 'name' => ['ru' => 'CS2'], 'is_active' => false]);

        $this->request('GET', '/api/v1/games', headers: ['Accept-Language' => 'en']);

        self::assertResponseIsSuccessful();
        self::assertSame([
            ['id' => 2, 'slug' => 'lineage-2', 'name' => 'Lineage 2', 'logo_url' => null],
            ['id' => 1, 'slug' => 'minecraft', 'name' => 'Майнкрафт', 'logo_url' => null],
        ], $this->data());

        $this->request('GET', '/api/v1/games/cs2');
        self::assertResponseStatusCodeSame(404);
    }

    public function testCatalogGroupsServersByPlacements(): void
    {
        $gameId = $this->createGame();
        $upcoming = $this->createGroup($gameId, 'upcoming');
        $popular = $this->group($gameId, 'popular', position: 2, serversLimit: 2);
        $this->group($gameId, 'hidden', active: false);

        $scryde = $this->createServer($gameId, 'Scryde');
        $asterios = $this->createServer($gameId, 'Asterios');
        $elmorelab = $this->createServer($gameId, 'Elmorelab');
        $inactive = $this->server($gameId, 'Inactive', active: false);

        $this->placement($asterios, $upcoming);
        $this->placement($elmorelab, $upcoming);
        $this->placement($scryde, $upcoming, ['type' => 'premium', 'position' => 2]);
        $this->placement($inactive, $upcoming);
        $this->placement($scryde, $popular, ['type' => 'premium', 'position' => 1]);
        $this->placement($asterios, $popular);
        $this->placement($elmorelab, $popular);
        $this->placement($asterios, $popular, [
            'starts_at' => (new \DateTimeImmutable('+1 day'))->format(\DATE_ATOM),
            'expires_at' => (new \DateTimeImmutable('+2 days'))->format(\DATE_ATOM),
        ], expectedStatus: 409);

        $this->request('GET', '/api/v1/games/lineage-2/catalog');

        self::assertResponseIsSuccessful();
        $catalog = $this->data();
        self::assertSame(['id' => $gameId, 'slug' => 'lineage-2', 'name' => 'Lineage 2', 'logo_url' => null], $catalog['game']);
        self::assertIsArray($catalog['groups']);
        self::assertSame(['upcoming', 'popular'], array_column($catalog['groups'], 'code'));

        [$upcomingGroup, $popularGroup] = $catalog['groups'];
        self::assertIsArray($upcomingGroup);
        self::assertIsArray($popularGroup);
        self::assertSame(['Scryde', 'Elmorelab', 'Asterios'], $this->serverNames($upcomingGroup));
        self::assertSame(['Scryde', 'Elmorelab'], $this->serverNames($popularGroup), 'Limited to 2 servers.');
        self::assertIsArray($upcomingGroup['servers']);
        $firstEntry = $upcomingGroup['servers'][0];
        self::assertIsArray($firstEntry);
        self::assertSame(['premium', 2], [$firstEntry['placement_type'], $firstEntry['position']]);
    }

    public function testStandardPlacementsFollowGroupSortMode(): void
    {
        $gameId = $this->createGame();
        $groups = [
            'popular' => $this->group($gameId, 'popular', position: 1),
            'upcoming' => $this->group($gameId, 'upcoming', position: 2, sortMode: 'opening_date_asc'),
            'opened' => $this->group($gameId, 'opened', position: 3, sortMode: 'opening_date_desc'),
        ];
        $servers = [
            'Undated old' => null,
            'January' => '2027-01-19',
            'December first' => '2026-12-10',
            'Undated new' => null,
            'November' => '2026-11-01',
            'December second' => '2026-12-10',
        ];

        foreach ($servers as $name => $openingDate) {
            $serverId = $this->server($gameId, $name, ['opening_date' => $openingDate]);

            foreach ($groups as $groupId) {
                $this->placement($serverId, $groupId);
            }
        }

        $premium = [
            'Premium 2' => [2, '2026-01-01'],
            'Premium 1 old' => [1, '2026-06-01'],
            'Premium 1 undated' => [1, null],
            'Premium 1 new' => [1, '2028-01-01'],
        ];

        foreach ($premium as $name => [$position, $openingDate]) {
            $serverId = $this->server($gameId, $name, ['opening_date' => $openingDate]);

            foreach ($groups as $groupId) {
                $this->placement($serverId, $groupId, ['type' => 'premium', 'position' => $position]);
            }
        }

        $premiumOrder = ['Premium 1 new', 'Premium 1 undated', 'Premium 1 old', 'Premium 2'];

        self::assertSame([
            'popular' => [...$premiumOrder, 'December second', 'November', 'Undated new', 'December first', 'January', 'Undated old'],
            'upcoming' => [...$premiumOrder, 'November', 'December second', 'December first', 'January', 'Undated new', 'Undated old'],
            'opened' => [...$premiumOrder, 'January', 'December second', 'December first', 'November', 'Undated new', 'Undated old'],
        ], $this->catalogServerNames());
    }

    public function testLimitIsAppliedAfterSortingAndSortModeChangeIsVisibleAtOnce(): void
    {
        $gameId = $this->createGame();
        $groupId = $this->group($gameId, 'opened', serversLimit: 3, sortMode: 'opening_date_desc');

        foreach (['Recent' => '2026-12-09', 'Middle' => '2026-11-20', 'Oldest' => '2026-10-01'] as $name => $openingDate) {
            $this->placement($this->server($gameId, $name, ['opening_date' => $openingDate]), $groupId);
        }

        $this->placement($this->server($gameId, 'Premium'), $groupId, ['type' => 'premium', 'position' => 1]);

        self::assertSame(['opened' => ['Premium', 'Recent', 'Middle']], $this->catalogServerNames());

        foreach (['opening_date_asc' => ['Premium', 'Oldest', 'Middle'], 'created_at' => ['Premium', 'Oldest', 'Middle'], 'opening_date_desc' => ['Premium', 'Recent', 'Middle']] as $sortMode => $expected) {
            $this->admin('PUT', '/api/v1/admin/server-groups/'.$groupId, ['code' => 'opened', 'title' => ['ru' => 'opened'], 'servers_limit' => 3, 'sort_mode' => $sortMode]);
            self::assertResponseIsSuccessful();
            self::assertSame(['opened' => $expected], $this->catalogServerNames(), $sortMode);
        }
    }

    public function testServersOfOneDayAreOrderedByOpeningTime(): void
    {
        $gameId = $this->createGame();
        $groups = [
            'upcoming' => $this->group($gameId, 'upcoming', position: 1, sortMode: 'opening_date_asc'),
            'opened' => $this->group($gameId, 'opened', position: 2, sortMode: 'opening_date_desc'),
        ];
        $servers = [
            'Next day' => ['2026-12-19', '00:30'],
            'Late' => ['2026-12-18', '13:00'],
            'Without time' => ['2026-12-18', '12:00'],
            'Early' => ['2026-12-18', '09:30'],
            'Previous day' => ['2026-12-17', '23:30'],
            'Undated' => [null, null],
        ];

        foreach ($servers as $name => [$openingDate, $openingTime]) {
            $serverId = $this->server($gameId, $name, ['opening_date' => $openingDate, 'opening_time' => $openingTime]);

            foreach ($groups as $groupId) {
                $this->placement($serverId, $groupId);
            }
        }

        $this->withoutOpeningTime('Without time');

        self::assertSame([
            'upcoming' => ['Previous day', 'Early', 'Late', 'Without time', 'Next day', 'Undated'],
            'opened' => ['Next day', 'Late', 'Early', 'Without time', 'Previous day', 'Undated'],
        ], $this->catalogServerNames());

        $this->request('GET', '/api/v1/games/lineage-2/servers?sort=opening_date&order=asc');
        self::assertSame(['Previous day', 'Early', 'Late', 'Without time', 'Next day', 'Undated'], array_column($this->data(), 'name'));

        $this->request('GET', '/api/v1/games/lineage-2/servers?sort=opening_date&order=desc');
        self::assertSame(['Next day', 'Late', 'Early', 'Without time', 'Previous day', 'Undated'], array_column($this->data(), 'name'));
    }

    public function testServerWithoutOpeningTimeIsReturnedWithDateOnly(): void
    {
        $gameId = $this->createGame();
        $groupId = $this->createGroup($gameId);
        $old = $this->server($gameId, 'Old', ['opening_date' => '2026-11-27', 'opening_time' => '12:00']);
        $timed = $this->server($gameId, 'Timed', ['opening_date' => '2026-12-11', 'opening_time' => '21:00']);
        $this->placement($old, $groupId);
        $this->placement($timed, $groupId);
        $this->withoutOpeningTime('Old');

        $expected = [
            'Timed' => ['2026-12-11', '21:00'],
            'Old' => ['2026-11-27', null],
        ];

        $this->request('GET', '/api/v1/games/lineage-2/servers');
        self::assertResponseIsSuccessful();
        self::assertSame($expected, $this->openingMoments($this->data()));

        $this->request('GET', '/api/v1/games/lineage-2/catalog');
        self::assertResponseIsSuccessful();
        $groups = $this->data()['groups'];
        self::assertIsArray($groups);
        self::assertIsArray($groups[0]);
        self::assertIsArray($groups[0]['servers']);
        self::assertSame($expected, $this->openingMoments(array_column($groups[0]['servers'], 'server')));

        $this->admin('GET', '/api/v1/admin/servers/'.$old);
        self::assertSame(['2026-11-27', null], [$this->data()['opening_date'], $this->data()['opening_time']]);
    }

    public function testLikesSortModeOrdersStandardPlacementsByLikes(): void
    {
        $gameId = $this->createGame();
        $groupId = $this->group($gameId, 'popular', sortMode: 'likes_count_desc');
        $servers = [
            'Zero' => [0, '2026-12-10'],
            'Few' => [2, '2027-01-01'],
            'Equal new' => [10, '2026-01-01'],
            'Most liked' => [300, null],
            'Equal old' => [10, null],
        ];
        $serverIds = [];

        foreach ($servers as $name => [$likes, $openingDate]) {
            $serverIds[] = $this->server($gameId, $name, ['likes_count' => $likes, 'opening_date' => $openingDate]);
        }

        // Placed in reverse order: equal likes are resolved by the placement date, not by the server date.
        foreach (array_reverse($serverIds) as $serverId) {
            $this->placement($serverId, $groupId);
        }

        $this->placement($this->server($gameId, 'Premium 2', ['likes_count' => 1000]), $groupId, ['type' => 'premium', 'position' => 2]);
        $this->placement($this->server($gameId, 'Premium 1'), $groupId, ['type' => 'premium', 'position' => 1]);

        self::assertSame(['popular' => ['Premium 1', 'Premium 2', 'Most liked', 'Equal new', 'Equal old', 'Few', 'Zero']], $this->catalogServerNames());

        $this->admin('PUT', '/api/v1/admin/server-groups/'.$groupId, ['code' => 'popular', 'title' => ['ru' => 'popular'], 'servers_limit' => 4, 'sort_mode' => 'likes_count_desc']);
        self::assertResponseIsSuccessful();
        self::assertSame(['popular' => ['Premium 1', 'Premium 2', 'Most liked', 'Equal new']], $this->catalogServerNames(), 'The limit hides the least liked servers.');
    }

    public function testLikesChangeMovesServerAtOnce(): void
    {
        $gameId = $this->createGame();
        $groupId = $this->group($gameId, 'popular', sortMode: 'likes_count_desc');
        $first = $this->server($gameId, 'First', ['likes_count' => 5]);
        $second = $this->server($gameId, 'Second', ['likes_count' => 3]);
        $this->placement($second, $groupId);
        $this->placement($first, $groupId);
        self::assertSame(['popular' => ['First', 'Second']], $this->catalogServerNames());

        $this->admin('PUT', '/api/v1/admin/servers/'.$first, ['name' => 'First', 'url' => 'https://example.com', 'likes_count' => 2]);
        self::assertResponseIsSuccessful();
        self::assertSame(['popular' => ['Second', 'First']], $this->catalogServerNames());

        foreach (['first@example.com', 'second@example.com'] as $email) {
            $this->request('POST', '/api/v1/servers/'.$first.'/like', token: $this->userToken($email));
            self::assertResponseIsSuccessful();
        }

        self::assertSame(['popular' => ['First', 'Second']], $this->catalogServerNames());
    }

    public function testNotStartedDisabledAndEndedPlacementsAreHidden(): void
    {
        $gameId = $this->createGame();
        $groupId = $this->createGroup($gameId);
        $future = $this->createServer($gameId, 'Future');
        $disabled = $this->createServer($gameId, 'Disabled');
        $ended = $this->createServer($gameId, 'Ended');
        $current = $this->createServer($gameId, 'Current');

        $this->placement($future, $groupId, [
            'starts_at' => (new \DateTimeImmutable('+1 day'))->format(\DATE_ATOM),
            'expires_at' => (new \DateTimeImmutable('+30 days'))->format(\DATE_ATOM),
        ]);
        $this->admin('POST', '/api/v1/admin/placements/'.$this->placement($disabled, $groupId).'/disable');
        $this->placement($ended, $groupId);
        $this->placement($current, $groupId);
        $this->connection()->executeStatement("UPDATE placements SET expires_at = NOW() - INTERVAL '1 minute' WHERE server_id = ?", [$ended]);
        static::getContainer()->get('app.tagged_cache')->clear();

        $this->request('GET', '/api/v1/games/lineage-2/catalog');
        $groups = $this->data()['groups'];
        self::assertIsArray($groups);
        self::assertIsArray($groups[0]);
        self::assertSame(['Current'], $this->serverNames($groups[0]));

        $this->request('GET', '/api/v1/games/lineage-2/servers');
        self::assertSame(['Current'], array_column($this->data(), 'name'));
    }

    public function testServerCardHasLocalizedAttributesFromCurrentTemplate(): void
    {
        $gameId = $this->createGame();
        $templateId = $this->createTemplate($gameId);
        $serverId = $this->server($gameId, 'Scryde', [
            'template_id' => $templateId,
            'description' => ['ru' => 'Описание', 'en' => 'Description'],
            'attributes' => [
                ['key' => 'rates', 'value' => ['ru' => 'x5 (рус)', 'en' => 'x5']],
                ['key' => 'chronicles', 'value' => 'high-five'],
                ['key' => 'modes', 'value' => ['pvp']],
            ],
        ]);
        $this->placement($serverId, $this->createGroup($gameId));

        $this->request('GET', '/api/v1/games/lineage-2/servers', headers: ['Accept-Language' => 'en']);

        $server = $this->data()[0] ?? null;
        self::assertIsArray($server);
        self::assertSame('Description', $server['description']);
        self::assertSame([
            ['key' => 'rates', 'type' => 'text', 'label' => 'Rates', 'value' => 'x5', 'value_label' => null],
            ['key' => 'chronicles', 'type' => 'select', 'label' => 'Chronicles', 'value' => 'high-five', 'value_label' => 'High Five'],
            ['key' => 'modes', 'type' => 'multi_select', 'label' => 'Режимы', 'value' => ['pvp'], 'value_label' => ['PvP']],
        ], $server['attributes']);
    }

    public function testCatalogGroupHasDisplayModeAndFullDescription(): void
    {
        $gameId = $this->createGame();
        $this->admin('POST', '/api/v1/admin/server-groups', ['game_id' => $gameId, 'code' => 'league', 'title' => ['ru' => 'Лига'], 'position' => 0, 'display_mode' => 'cards']);
        self::assertResponseStatusCodeSame(201);
        $cardsId = $this->intAt($this->data(), 'id');
        $listId = $this->group($gameId, 'plain', 1);

        $ru = str_repeat("Строка описания с переносами\n", 120).'https://example.com/a?b=1 <script>alert(1)</script>';
        $en = str_repeat("Description line\n\n", 200).'https://example.com/en';
        self::assertGreaterThan(3000, mb_strlen($ru));
        self::assertGreaterThan(3000, mb_strlen($en));
        $serverId = $this->server($gameId, 'рое 2', ['description' => ['ru' => $ru, 'en' => $en]]);
        $this->placement($serverId, $cardsId);
        $this->placement($serverId, $listId);

        foreach (['ru' => $ru, 'en' => $en] as $locale => $expected) {
            $this->request('GET', '/api/v1/games/lineage-2/catalog', headers: ['Accept-Language' => $locale]);
            self::assertResponseIsSuccessful();
            $groups = $this->data()['groups'];
            self::assertIsArray($groups);
            self::assertSame(['cards', 'list'], array_column($groups, 'display_mode'));
            self::assertSame($expected, $this->firstCatalogServer()['description']);
        }
    }

    public function testDisplayModeChangeIsVisibleAtOnce(): void
    {
        $gameId = $this->createGame();
        $groupId = $this->group($gameId, 'league');
        $this->request('GET', '/api/v1/games/lineage-2/catalog');
        self::assertSame(['list'], array_column($this->catalogGroups(), 'display_mode'));

        $this->admin('PUT', '/api/v1/admin/server-groups/'.$groupId, ['code' => 'league', 'title' => ['ru' => 'league'], 'display_mode' => 'cards']);
        self::assertResponseIsSuccessful();

        $this->request('GET', '/api/v1/games/lineage-2/catalog');
        self::assertSame(['cards'], array_column($this->catalogGroups(), 'display_mode'));
    }

    public function testAdminChangesInvalidateCache(): void
    {
        $gameId = $this->createGame();
        $templateId = $this->createTemplate($gameId);
        $serverId = $this->server($gameId, 'Scryde', [
            'template_id' => $templateId,
            'attributes' => [['key' => 'rates', 'value' => ['ru' => 'x5']]],
        ]);
        $this->placement($serverId, $this->createGroup($gameId));

        $this->request('GET', '/api/v1/games/lineage-2/catalog', headers: ['Accept-Language' => 'ru']);
        self::assertSame('Рейты', $this->firstAttributeLabel());

        $this->admin('PUT', '/api/v1/admin/attribute-templates/'.$templateId, [
            'name' => 'Lineage 2',
            'fields' => [['key' => 'rates', 'type' => 'text', 'label' => ['ru' => 'Рейты опыта'], 'required' => true]],
        ]);
        $this->request('GET', '/api/v1/games/lineage-2/catalog', headers: ['Accept-Language' => 'ru']);
        self::assertSame('Рейты опыта', $this->firstAttributeLabel());

        $this->admin('PUT', '/api/v1/admin/servers/'.$serverId, [
            'template_id' => $templateId,
            'name' => 'Scryde',
            'url' => 'https://example.com',
            'online' => 777,
            'attributes' => [['key' => 'rates', 'value' => ['ru' => 'x5']]],
        ]);
        $this->request('GET', '/api/v1/games/lineage-2/catalog');
        self::assertSame(777, $this->firstCatalogServer()['online']);

        $this->admin('PUT', '/api/v1/admin/servers/'.$serverId, ['name' => 'Scryde', 'url' => 'https://example.com', 'template_id' => $templateId, 'is_active' => false, 'attributes' => [['key' => 'rates', 'value' => ['ru' => 'x5']]]]);
        $this->request('GET', '/api/v1/games/lineage-2/catalog');
        $groups = $this->data()['groups'];
        self::assertIsArray($groups);
        self::assertIsArray($groups[0]);
        self::assertSame([], $groups[0]['servers']);
    }

    public function testServersAreFilteredSortedAndPaginated(): void
    {
        $gameId = $this->createGame();
        $templateId = $this->createTemplate($gameId);
        $groupId = $this->createGroup($gameId);
        $servers = [
            'Scryde' => ['high-five', ['pvp'], 300],
            'Asterios' => ['interlude', ['pve'], 100],
            'Elmorelab' => ['interlude', ['pvp', 'pve'], 200],
        ];

        foreach ($servers as $name => [$chronicles, $modes, $likes]) {
            $this->placement($this->server($gameId, $name, [
                'template_id' => $templateId,
                'likes_count' => $likes,
                'attributes' => [
                    ['key' => 'rates', 'value' => ['ru' => 'x1']],
                    ['key' => 'chronicles', 'value' => $chronicles],
                    ['key' => 'modes', 'value' => $modes],
                ],
            ]), $groupId);
        }

        $this->request('GET', '/api/v1/games/lineage-2/servers?chronicles=interlude&sort=likes_count&order=asc');
        self::assertSame(['Asterios', 'Elmorelab'], array_column($this->data(), 'name'));

        $this->request('GET', '/api/v1/games/lineage-2/servers?chronicles=interlude,high-five&modes=pvp&sort=likes_count');
        self::assertSame(['Scryde', 'Elmorelab'], array_column($this->data(), 'name'));

        $this->request('GET', '/api/v1/games/lineage-2/servers?search=STER');
        self::assertSame(['Asterios'], array_column($this->data(), 'name'));

        foreach (['%20STER', 'STER%20', '%20%20STER%09'] as $search) {
            $this->request('GET', '/api/v1/games/lineage-2/servers?search='.$search);
            self::assertSame(['Asterios'], array_column($this->data(), 'name'), $search);
        }

        $this->request('GET', '/api/v1/games/lineage-2/servers?search=%20%20%20');
        self::assertResponseIsSuccessful();
        self::assertCount(3, $this->data());

        $this->request('GET', '/api/v1/games/lineage-2/servers?search='.str_repeat('%20', 300).'STER');
        self::assertSame(['Asterios'], array_column($this->data(), 'name'));

        $this->request('GET', '/api/v1/games/lineage-2/servers?search='.str_repeat('a', 256));
        self::assertResponseStatusCodeSame(422);

        $this->request('GET', '/api/v1/games/lineage-2/servers?sort=name&order=asc&per_page=2&page=2');
        self::assertSame(['Scryde'], array_column($this->data(), 'name'));
        self::assertSame(['page' => 2, 'per_page' => 2, 'total' => 3], $this->json()['meta'] ?? null);
    }

    public function testRejectsUnknownFiltersAndValues(): void
    {
        $gameId = $this->createGame();
        $this->createTemplate($gameId);

        $this->request('GET', '/api/v1/games/lineage-2/servers?rates=x5&chronicles=classic&color=red');

        self::assertResponseStatusCodeSame(422);
        self::assertSame('invalid_filters', $this->errorCode());
        self::assertSame(['chronicles', 'color', 'rates'], $this->violationFields());

        $this->request('GET', '/api/v1/games/lineage-2/servers?sort=price');
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['sort'], $this->violationFields());
    }

    public function testFiltersDescribeFilterableTemplateFields(): void
    {
        $gameId = $this->createGame();
        $templateId = $this->createTemplate($gameId);
        $groupId = $this->createGroup($gameId);
        $this->placement($this->server($gameId, 'First', ['template_id' => $templateId, 'attributes' => [
            ['key' => 'rates', 'value' => ['ru' => 'x1']], ['key' => 'chronicles', 'value' => 'high-five'], ['key' => 'modes', 'value' => ['pvp']],
        ]]), $groupId);
        $this->placement($this->server($gameId, 'Second', ['template_id' => $templateId, 'attributes' => [
            ['key' => 'rates', 'value' => ['ru' => 'x1']], ['key' => 'chronicles', 'value' => 'interlude'], ['key' => 'modes', 'value' => ['pve']],
        ]]), $groupId);

        $this->request('GET', '/api/v1/games/lineage-2/filters', headers: ['Accept-Language' => 'en']);

        self::assertResponseIsSuccessful();
        self::assertSame([
            [
                'key' => 'chronicles',
                'type' => 'select',
                'label' => 'Chronicles',
                'options' => [['value' => 'high-five', 'label' => 'High Five', 'rate_group' => null], ['value' => 'interlude', 'label' => 'Interlude', 'rate_group' => null]],
            ],
            [
                'key' => 'modes',
                'type' => 'multi_select',
                'label' => 'Режимы',
                'options' => [['value' => 'pvp', 'label' => 'PvP', 'rate_group' => null], ['value' => 'pve', 'label' => 'PvE', 'rate_group' => null]],
            ],
        ], $this->data());
    }

    public function testFilterOptionValueMadeOfDigitsIsReturnedAsStringInOrder(): void
    {
        $gameId = $this->createGame();
        $this->admin('POST', '/api/v1/admin/attribute-templates', [
            'game_id' => $gameId,
            'name' => 'Lineage 2',
            'fields' => [[
                'key' => 'rank',
                'type' => 'select',
                'label' => ['ru' => 'Ранг'],
                'filterable' => true,
                'position' => 1,
                'options' => [
                    ['value' => 'alpha', 'label' => ['ru' => 'Альфа']],
                    ['value' => '2', 'label' => ['ru' => 'Два']],
                    ['value' => 'beta', 'label' => ['ru' => 'Бета']],
                    ['value' => '10', 'label' => ['ru' => 'Десять']],
                ],
            ]],
        ]);
        self::assertResponseStatusCodeSame(201);
        $templateId = $this->intAt($this->data(), 'id');
        $this->placement($this->server($gameId, 'Numeric', [
            'template_id' => $templateId,
            'attributes' => [['key' => 'rank', 'value' => '2']],
        ]), $this->createGroup($gameId));
        $this->placement($this->server($gameId, 'Other', [
            'template_id' => $templateId,
            'attributes' => [['key' => 'rank', 'value' => 'alpha']],
        ]), $this->createGroup($gameId, 'second'));

        $this->request('GET', '/api/v1/games/lineage-2/filters');

        self::assertResponseIsSuccessful();
        self::assertSame([[
            'key' => 'rank',
            'type' => 'select',
            'label' => 'Ранг',
            'options' => [
                ['value' => 'alpha', 'label' => 'Альфа', 'rate_group' => null],
                ['value' => '2', 'label' => 'Два', 'rate_group' => null],
            ],
        ]], $this->data(), 'Options without visible servers (T-118) are left out.');

        $this->request('GET', '/api/v1/games/lineage-2/servers?rank=2');
        self::assertResponseIsSuccessful();
        self::assertSame(['Numeric'], array_column($this->data(), 'name'));
    }

    /**
     * @return list<mixed>
     */
    private function catalogGroups(): array
    {
        $groups = $this->data()['groups'] ?? null;
        self::assertIsArray($groups);

        return array_values($groups);
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function placement(int $serverId, int $groupId, array $overrides = [], int $expectedStatus = 201): int
    {
        $this->admin('POST', '/api/v1/admin/placements', $this->placementBody($serverId, $groupId, $overrides));
        self::assertResponseStatusCodeSame($expectedStatus);

        return 201 === $expectedStatus ? $this->intAt($this->data(), 'id') : 0;
    }

    /**
     * @param array<string, mixed> $fields an opening date without opening_time gets 12:00
     */
    private function server(int $gameId, string $name, array $fields = [], bool $active = true): int
    {
        if (null !== ($fields['opening_date'] ?? null)) {
            $fields += ['opening_time' => '12:00'];
        }

        $this->admin('POST', '/api/v1/admin/servers', ['game_id' => $gameId, 'name' => $name, 'url' => 'https://example.com', 'is_active' => $active] + $fields);
        self::assertResponseStatusCodeSame(201);

        return $this->intAt($this->data(), 'id');
    }

    /**
     * A server saved before opening time existed: the API no longer accepts a date without time.
     */
    private function withoutOpeningTime(string $name): void
    {
        $this->connection()->executeStatement('UPDATE servers SET opening_time = NULL WHERE name = ?', [$name]);
        static::getContainer()->get('app.tagged_cache')->clear();
    }

    /**
     * @param array<mixed> $servers
     *
     * @return array<string, array{mixed, mixed}> opening date and time by server name
     */
    private function openingMoments(array $servers): array
    {
        $moments = [];

        foreach ($servers as $server) {
            self::assertIsArray($server);
            $moments[$this->stringAt($server, 'name')] = [$server['opening_date'] ?? null, $server['opening_time'] ?? null];
        }

        return $moments;
    }

    private function group(int $gameId, string $code, int $position = 0, ?int $serversLimit = null, bool $active = true, string $sortMode = 'created_at'): int
    {
        $this->admin('POST', '/api/v1/admin/server-groups', [
            'game_id' => $gameId,
            'code' => $code,
            'title' => ['ru' => $code],
            'position' => $position,
            'servers_limit' => $serversLimit,
            'is_active' => $active,
            'sort_mode' => $sortMode,
        ]);
        self::assertResponseStatusCodeSame(201);

        return $this->intAt($this->data(), 'id');
    }

    /**
     * @return array<string, list<mixed>> server names by group code
     */
    private function catalogServerNames(): array
    {
        $this->request('GET', '/api/v1/games/lineage-2/catalog');
        self::assertResponseIsSuccessful();
        $groups = $this->data()['groups'];
        self::assertIsArray($groups);
        $names = [];

        foreach ($groups as $group) {
            self::assertIsArray($group);
            $names[$this->stringAt($group, 'code')] = $this->serverNames($group);
        }

        return $names;
    }

    /**
     * @param array<mixed> $group
     *
     * @return list<mixed>
     */
    private function serverNames(array $group): array
    {
        self::assertIsArray($group['servers']);

        return array_values(array_map(
            static fn (mixed $entry): mixed => \is_array($entry) && \is_array($entry['server'] ?? null) ? $entry['server']['name'] ?? null : null,
            $group['servers'],
        ));
    }

    /**
     * @return array<mixed>
     */
    private function firstCatalogServer(): array
    {
        $groups = $this->data()['groups'] ?? null;
        self::assertIsArray($groups);
        $group = $groups[0] ?? null;
        self::assertIsArray($group);
        self::assertIsArray($group['servers']);
        $entry = $group['servers'][0] ?? null;
        self::assertIsArray($entry);
        self::assertIsArray($entry['server']);

        return $entry['server'];
    }

    private function firstAttributeLabel(): mixed
    {
        $attributes = $this->firstCatalogServer()['attributes'];
        self::assertIsArray($attributes);
        self::assertIsArray($attributes[0]);

        return $attributes[0]['label'];
    }
}
