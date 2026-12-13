<?php

declare(strict_types=1);

namespace App\Tests\Functional\Catalog;

final class GameAdminTest extends CatalogAdminTestCase
{
    public function testCrud(): void
    {
        $this->admin('POST', '/api/v1/admin/games', ['slug' => 'lineage-2', 'name' => ['ru' => 'Линейдж 2', 'en' => 'Lineage 2'], 'position' => 5]);

        self::assertResponseStatusCodeSame(201);
        $created = $this->data();
        self::assertSame('lineage-2', $created['slug']);
        self::assertSame(['ru' => 'Линейдж 2', 'en' => 'Lineage 2'], $created['name']);
        self::assertSame(5, $created['position']);
        self::assertTrue($created['is_active']);
        $id = $this->intAt($created, 'id');

        $this->admin('PUT', '/api/v1/admin/games/'.$id, ['slug' => 'l2', 'name' => ['ru' => 'Lineage 2'], 'position' => 1, 'is_active' => false]);
        self::assertResponseIsSuccessful();
        self::assertSame(['ru' => 'Lineage 2'], $this->data()['name']);

        $this->admin('GET', '/api/v1/admin/games/'.$id);
        self::assertResponseIsSuccessful();
        self::assertSame('l2', $this->data()['slug']);
        self::assertFalse($this->data()['is_active']);

        $this->admin('DELETE', '/api/v1/admin/games/'.$id);
        self::assertResponseStatusCodeSame(204);

        $this->admin('GET', '/api/v1/admin/games/'.$id);
        self::assertResponseStatusCodeSame(404);
        self::assertSame('not_found', $this->errorCode());
    }

    public function testListIsPaginatedAndOrderedByPosition(): void
    {
        $this->admin('POST', '/api/v1/admin/games', ['slug' => 'minecraft', 'name' => ['ru' => 'Minecraft'], 'position' => 2]);
        $this->admin('POST', '/api/v1/admin/games', ['slug' => 'lineage-2', 'name' => ['ru' => 'Lineage 2'], 'position' => 1]);
        $this->admin('POST', '/api/v1/admin/games', ['slug' => 'cs2', 'name' => ['ru' => 'CS2'], 'position' => 3]);

        $this->admin('GET', '/api/v1/admin/games?page=1&per_page=2');

        self::assertResponseIsSuccessful();
        $json = $this->json();
        self::assertSame(['page' => 1, 'per_page' => 2, 'total' => 3], $json['meta']);
        self::assertIsArray($json['data']);
        self::assertSame(['lineage-2', 'minecraft'], array_column($json['data'], 'slug'));

        $this->admin('GET', '/api/v1/admin/games?search=craft');
        self::assertSame(['minecraft'], array_column($this->data(), 'slug'));

        foreach (['Lineage', 'lineage', 'LINEAGE', '%20LiNeAgE%20'] as $term) {
            $this->admin('GET', '/api/v1/admin/games?search='.$term);
            self::assertSame(['lineage-2'], array_column($this->data(), 'slug'), $term);
        }

        $this->admin('GET', '/api/v1/admin/games?search=%20craft%20');
        self::assertSame(['minecraft'], array_column($this->data(), 'slug'));

        $this->admin('GET', '/api/v1/admin/games?search=%20%20');
        self::assertCount(3, $this->data());
    }

    public function testSlugMustBeUnique(): void
    {
        $this->createGame('lineage-2');

        $this->admin('POST', '/api/v1/admin/games', ['slug' => 'lineage-2', 'name' => ['ru' => 'Другая']]);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('game_slug_taken', $this->errorCode());
    }

    public function testRejectsInvalidSlugAndMissingRussianName(): void
    {
        $this->admin('POST', '/api/v1/admin/games', ['slug' => 'Lineage 2', 'name' => ['ru' => 'Lineage 2']]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('invalid_slug', $this->errorCode());

        $this->admin('POST', '/api/v1/admin/games', ['slug' => 'lineage-2', 'name' => ['en' => 'Lineage 2']]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['name.ru'], $this->violationFields());
    }

    public function testRejectsSlugWithTrailingNewline(): void
    {
        $this->admin('POST', '/api/v1/admin/games', ['slug' => "newline-game\n", 'name' => ['ru' => 'X']]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('invalid_slug', $this->errorCode());
    }

    public function testGameWithServersCannotBeDeleted(): void
    {
        $gameId = $this->createGame();
        $this->createServer($gameId);

        $this->admin('DELETE', '/api/v1/admin/games/'.$gameId);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('game_in_use', $this->errorCode());
    }

    public function testRequiresAdminToken(): void
    {
        $this->request('GET', '/api/v1/admin/games');

        self::assertResponseStatusCodeSame(401);
    }
}
