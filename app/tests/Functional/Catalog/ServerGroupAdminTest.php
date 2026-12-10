<?php

declare(strict_types=1);

namespace App\Tests\Functional\Catalog;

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
