<?php

declare(strict_types=1);

namespace App\Tests\Functional\Catalog;

/**
 * T-136: the VIP mark of a server (is_vip). Servers placed by the administration have it; the administrator can switch it off.
 */
final class ServerVipMarkTest extends CatalogAdminTestCase
{
    private int $gameId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gameId = $this->createGame();
    }

    public function testNewServerIsVipUnlessSaidOtherwise(): void
    {
        $this->admin('POST', '/api/v1/admin/servers', ['game_id' => $this->gameId, 'name' => 'Placed', 'url' => 'https://example.com']);
        self::assertResponseStatusCodeSame(201);
        self::assertTrue($this->data()['is_vip']);

        $this->admin('POST', '/api/v1/admin/servers', ['game_id' => $this->gameId, 'name' => 'Imported', 'url' => 'https://example.com', 'is_vip' => false]);
        self::assertResponseStatusCodeSame(201);
        self::assertFalse($this->data()['is_vip']);

        $this->admin('POST', '/api/v1/admin/servers', ['game_id' => $this->gameId, 'name' => 'Null', 'url' => 'https://example.com', 'is_vip' => null]);
        self::assertResponseStatusCodeSame(201);
        self::assertTrue($this->data()['is_vip']);
    }

    public function testUpdateKeepsTheMarkWhenItIsNotSent(): void
    {
        $this->admin('POST', '/api/v1/admin/servers', ['game_id' => $this->gameId, 'name' => 'Imported', 'url' => 'https://example.com', 'is_vip' => false]);
        $id = $this->intAt($this->data(), 'id');

        $this->admin('PUT', '/api/v1/admin/servers/'.$id, ['name' => 'Renamed', 'url' => 'https://example.com']);
        self::assertResponseIsSuccessful();
        self::assertSame(['Renamed', false], [$this->data()['name'], $this->data()['is_vip']], 'An admin form without the field does not make the server VIP.');

        $this->admin('PUT', '/api/v1/admin/servers/'.$id, ['name' => 'Renamed', 'url' => 'https://example.com', 'is_vip' => true]);
        self::assertTrue($this->data()['is_vip']);

        $this->admin('GET', '/api/v1/admin/servers/'.$id);
        self::assertTrue($this->data()['is_vip']);

        $this->admin('PUT', '/api/v1/admin/servers/'.$id, ['name' => 'Renamed', 'url' => 'https://example.com', 'is_vip' => false]);
        self::assertFalse($this->data()['is_vip']);
    }

    public function testWrongTypeIsRejected(): void
    {
        $this->admin('POST', '/api/v1/admin/servers', ['game_id' => $this->gameId, 'name' => 'Placed', 'url' => 'https://example.com', 'is_vip' => 'yes']);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->connection()->fetchOne('SELECT COUNT(*) FROM servers'));
    }

    public function testPublicListsShowTheMarkAndFollowItsChange(): void
    {
        $group = $this->createGroup($this->gameId);
        $vip = $this->createServer($this->gameId, 'Placed');
        $this->admin('POST', '/api/v1/admin/servers', ['game_id' => $this->gameId, 'name' => 'Imported', 'url' => 'https://example.com', 'is_vip' => false]);
        $imported = $this->intAt($this->data(), 'id');
        foreach ([$vip, $imported] as $server) {
            $this->admin('POST', '/api/v1/admin/placements', $this->placementBody($server, $group));
            self::assertResponseStatusCodeSame(201);
        }

        self::assertSame(['Imported' => false, 'Placed' => true], $this->listed());
        self::assertSame(['Imported' => false, 'Placed' => true], $this->catalogued());

        $this->admin('PUT', '/api/v1/admin/servers/'.$imported, ['name' => 'Imported', 'url' => 'https://example.com', 'is_vip' => true]);
        self::assertResponseIsSuccessful();

        self::assertSame(['Imported' => true, 'Placed' => true], $this->listed(), 'The change resets the cache of the game.');
        self::assertSame(['Imported' => true, 'Placed' => true], $this->catalogued());
    }

    /**
     * @return array<string, bool> name => is_vip of GET /games/{slug}/servers
     */
    private function listed(): array
    {
        $this->request('GET', '/api/v1/games/lineage-2/servers?sort=name&order=asc');
        self::assertResponseIsSuccessful();

        return $this->marks($this->data());
    }

    /**
     * @return array<string, bool> name => is_vip of the servers of the first group of GET /games/{slug}/catalog
     */
    private function catalogued(): array
    {
        $this->request('GET', '/api/v1/games/lineage-2/catalog');
        self::assertResponseIsSuccessful();
        $groups = $this->data()['groups'];
        self::assertIsArray($groups);
        self::assertIsArray($groups[0]);
        self::assertIsArray($groups[0]['servers']);

        $marks = $this->marks(array_column($groups[0]['servers'], 'server'));
        ksort($marks);

        return $marks;
    }

    /**
     * @param array<mixed> $servers
     *
     * @return array<string, bool>
     */
    private function marks(array $servers): array
    {
        $marks = [];
        foreach ($servers as $server) {
            self::assertIsArray($server);
            self::assertIsString($server['name']);
            self::assertIsBool($server['is_vip']);
            $marks[$server['name']] = $server['is_vip'];
        }

        return $marks;
    }
}
