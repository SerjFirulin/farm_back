<?php

declare(strict_types=1);

namespace App\Tests\Functional\Catalog;

use PHPUnit\Framework\Attributes\DataProvider;

final class ServerGroupAdminTest extends CatalogAdminTestCase
{
    public function testCrudAndOrdering(): void
    {
        $gameId = $this->createGame();

        $this->admin('POST', '/api/v1/admin/server-groups', ['game_id' => $gameId, 'code' => 'popular', 'title' => ['ru' => 'Популярные', 'en' => 'Popular'], 'position' => 2, 'servers_limit' => 10]);
        self::assertResponseStatusCodeSame(201);
        $popular = $this->data();
        self::assertSame(10, $popular['servers_limit']);

        $this->admin('POST', '/api/v1/admin/server-groups', ['game_id' => $gameId, 'code' => 'upcoming', 'title' => ['ru' => 'Скоро откроются'], 'position' => 1]);
        self::assertResponseStatusCodeSame(201);

        $this->admin('GET', '/api/v1/admin/server-groups?game_id='.$gameId);
        self::assertSame(['upcoming', 'popular'], array_column($this->data(), 'code'));

        $this->admin('PUT', '/api/v1/admin/server-groups/'.$this->intAt($popular, 'id'), ['code' => 'popular', 'title' => ['ru' => 'Топ'], 'is_active' => false]);
        self::assertResponseIsSuccessful();
        self::assertFalse($this->data()['is_active']);
        self::assertNull($this->data()['servers_limit']);

        $this->admin('DELETE', '/api/v1/admin/server-groups/'.$this->intAt($popular, 'id'));
        self::assertResponseStatusCodeSame(204);
    }

    public function testSortModeIsSavedAndDefaultsToCreationDate(): void
    {
        $gameId = $this->createGame();
        $body = ['code' => 'upcoming', 'title' => ['ru' => 'Скоро откроются']];

        $this->admin('POST', '/api/v1/admin/server-groups', ['game_id' => $gameId] + $body);
        self::assertResponseStatusCodeSame(201);
        self::assertSame('created_at', $this->data()['sort_mode']);
        $uri = '/api/v1/admin/server-groups/'.$this->intAt($this->data(), 'id');

        foreach ([$this->adminToken, $this->administratorToken()] as $index => $token) {
            $mode = ['opening_date_asc', 'opening_date_desc'][$index];
            $this->request('PUT', $uri, $body + ['sort_mode' => $mode], $token);
            self::assertResponseIsSuccessful();
            self::assertSame($mode, $this->data()['sort_mode']);

            $this->request('GET', $uri, token: $token);
            self::assertSame($mode, $this->data()['sort_mode']);
        }

        $this->admin('GET', '/api/v1/admin/server-groups');
        self::assertSame(['opening_date_desc'], array_column($this->data(), 'sort_mode'));

        $this->admin('PUT', $uri, $body);
        self::assertResponseIsSuccessful();
        self::assertSame('created_at', $this->data()['sort_mode'], 'PUT replaces the group, omitted fields get their defaults.');

        $this->admin('POST', '/api/v1/admin/server-groups', ['game_id' => $gameId, 'code' => 'opened', 'sort_mode' => 'opening_date_desc'] + $body);
        self::assertResponseStatusCodeSame(201);
        self::assertSame('opening_date_desc', $this->data()['sort_mode']);

        $this->admin('POST', '/api/v1/admin/server-groups', ['game_id' => $gameId, 'code' => 'popular', 'sort_mode' => 'likes_count_desc'] + $body);
        self::assertResponseStatusCodeSame(201);
        self::assertSame('likes_count_desc', $this->data()['sort_mode']);

        $this->admin('PUT', $uri, $body + ['sort_mode' => 'likes_count_desc']);
        self::assertResponseIsSuccessful();
        $this->admin('GET', $uri);
        self::assertSame('likes_count_desc', $this->data()['sort_mode']);
    }

    #[DataProvider('invalidSortModes')]
    public function testRejectsInvalidSortMode(mixed $sortMode): void
    {
        $gameId = $this->createGame();
        $body = ['code' => 'upcoming', 'title' => ['ru' => 'Скоро откроются']];
        $this->admin('POST', '/api/v1/admin/server-groups', ['game_id' => $gameId, 'sort_mode' => 'opening_date_asc'] + $body);
        $uri = '/api/v1/admin/server-groups/'.$this->intAt($this->data(), 'id');

        $this->admin('POST', '/api/v1/admin/server-groups', ['game_id' => $gameId, 'code' => 'opened', 'sort_mode' => $sortMode] + $body);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('validation_failed', $this->errorCode());
        self::assertSame(['sort_mode'], $this->violationFields());

        $this->admin('PUT', $uri, ['sort_mode' => $sortMode] + $body);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('validation_failed', $this->errorCode());
        self::assertSame(['sort_mode'], $this->violationFields());

        $this->admin('GET', '/api/v1/admin/server-groups');
        self::assertSame(['opening_date_asc'], array_column($this->data(), 'sort_mode'));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function invalidSortModes(): iterable
    {
        yield 'unknown' => ['opening_date'];
        yield 'likes without direction' => ['likes_count'];
        yield 'empty' => [''];
        yield 'null' => [null];
        yield 'number' => [1];
    }

    public function testDisplayModeIsSavedAndDefaultsToList(): void
    {
        $gameId = $this->createGame();
        $body = ['code' => 'league', 'title' => ['ru' => 'Старт лиги']];

        $this->admin('POST', '/api/v1/admin/server-groups', ['game_id' => $gameId] + $body);
        self::assertResponseStatusCodeSame(201);
        self::assertSame('list', $this->data()['display_mode']);
        $uri = '/api/v1/admin/server-groups/'.$this->intAt($this->data(), 'id');

        foreach ([$this->adminToken, $this->administratorToken()] as $index => $token) {
            $mode = ['cards', 'list'][$index];
            $this->request('PUT', $uri, $body + ['display_mode' => $mode], $token);
            self::assertResponseIsSuccessful();
            self::assertSame($mode, $this->data()['display_mode']);

            $this->request('GET', $uri, token: $token);
            self::assertSame($mode, $this->data()['display_mode']);
        }

        $this->admin('PUT', $uri, $body + ['display_mode' => 'cards']);
        $this->admin('GET', '/api/v1/admin/server-groups?game_id='.$gameId);
        self::assertSame(['cards'], array_column($this->data(), 'display_mode'));

        $this->admin('PUT', $uri, $body);
        self::assertResponseIsSuccessful();
        self::assertSame('list', $this->data()['display_mode'], 'PUT replaces the group, omitted fields get their defaults.');

        $this->admin('POST', '/api/v1/admin/server-groups', ['game_id' => $gameId, 'code' => 'cards', 'display_mode' => 'cards'] + $body);
        self::assertResponseStatusCodeSame(201);
        self::assertSame('cards', $this->data()['display_mode']);
    }

    #[DataProvider('invalidSortModes')]
    public function testRejectsInvalidDisplayMode(mixed $displayMode): void
    {
        $gameId = $this->createGame();
        $body = ['code' => 'league', 'title' => ['ru' => 'Старт лиги']];
        $this->admin('POST', '/api/v1/admin/server-groups', ['game_id' => $gameId, 'display_mode' => 'cards'] + $body);
        $uri = '/api/v1/admin/server-groups/'.$this->intAt($this->data(), 'id');

        $this->admin('POST', '/api/v1/admin/server-groups', ['game_id' => $gameId, 'code' => 'other', 'display_mode' => $displayMode] + $body);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('validation_failed', $this->errorCode());
        self::assertSame(['display_mode'], $this->violationFields());

        $this->admin('PUT', $uri, ['display_mode' => $displayMode] + $body);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['display_mode'], $this->violationFields());

        $this->admin('GET', $uri);
        self::assertSame('cards', $this->data()['display_mode']);
    }

    public function testCodeIsUniqueWithinGame(): void
    {
        $lineage = $this->createGame('lineage-2');
        $minecraft = $this->createGame('minecraft');
        $this->createGroup($lineage, 'upcoming');

        $this->createGroup($minecraft, 'upcoming');

        $this->admin('POST', '/api/v1/admin/server-groups', ['game_id' => $lineage, 'code' => 'upcoming', 'title' => ['ru' => 'Дубль']]);
        self::assertResponseStatusCodeSame(409);
        self::assertSame('group_code_taken', $this->errorCode());
    }

    public function testGroupWithPlacementsCannotBeDeleted(): void
    {
        $gameId = $this->createGame();
        $groupId = $this->createGroup($gameId);
        $this->admin('POST', '/api/v1/admin/placements', $this->placementBody($this->createServer($gameId), $groupId));

        $this->admin('DELETE', '/api/v1/admin/server-groups/'.$groupId);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('group_has_placements', $this->errorCode());
    }
}
