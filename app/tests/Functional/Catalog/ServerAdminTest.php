<?php

declare(strict_types=1);

namespace App\Tests\Functional\Catalog;

final class ServerAdminTest extends CatalogAdminTestCase
{
    public function testCreateWithTemplateAndCustomAttributes(): void
    {
        $gameId = $this->createGame();
        $templateId = $this->createTemplate($gameId);

        $this->admin('POST', '/api/v1/admin/servers', [
            'game_id' => $gameId,
            'template_id' => $templateId,
            'name' => 'Scryde',
            'url' => 'https://scryde.example',
            'description' => ['ru' => 'Описание', 'en' => 'Description'],
            'likes_count' => 250,
            'online' => 1200,
            'max_online' => 3000,
            'opening_date' => '2026-11-27',
            'attributes' => [
                ['key' => 'modes', 'value' => ['pvp', 'pve']],
                ['key' => 'chronicles', 'value' => 'high-five'],
                ['key' => 'rates', 'value' => ['ru' => 'x5', 'en' => 'x5']],
            ],
            'custom_attributes' => [
                ['key' => 'bonus', 'type' => 'text', 'label' => ['ru' => 'Бонус'], 'value' => ['ru' => 'Стартовый набор'], 'position' => 0],
            ],
        ]);

        self::assertResponseStatusCodeSame(201);
        $server = $this->data();
        self::assertSame(250, $server['likes_count']);
        self::assertSame('2026-11-27', $server['opening_date']);
        self::assertSame(['ru' => 'Описание', 'en' => 'Description'], $server['description']);
        self::assertTrue($server['is_active']);
        self::assertSame([
            ['key' => 'rates', 'value' => ['ru' => 'x5', 'en' => 'x5']],
            ['key' => 'chronicles', 'value' => 'high-five'],
            ['key' => 'modes', 'value' => ['pvp', 'pve']],
        ], $server['attributes']);
        self::assertSame([
            ['key' => 'bonus', 'type' => 'text', 'label' => ['ru' => 'Бонус'], 'value' => ['ru' => 'Стартовый набор'], 'position' => 0],
        ], $server['custom_attributes']);
    }

    public function testNullCharacterInNameIsRejectedOnCreateAndUpdate(): void
    {
        $gameId = $this->createGame();
        $serverId = $this->createServer($gameId, 'Scryde');
        $this->admin('GET', '/api/v1/admin/servers/'.$serverId);
        $before = $this->data();

        $this->admin('POST', '/api/v1/admin/servers', ['game_id' => $gameId, 'name' => "before\0after", 'url' => 'https://example.com']);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('validation_failed', $this->errorCode());
        self::assertSame(['name'], $this->violationFields());

        $this->admin('PUT', '/api/v1/admin/servers/'.$serverId, ['name' => "before\0after", 'url' => 'https://example.com']);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('validation_failed', $this->errorCode());
        self::assertSame(['name'], $this->violationFields());

        $this->admin('GET', '/api/v1/admin/servers?game_id='.$gameId);
        self::assertSame(['Scryde'], array_column($this->data(), 'name'), 'No server is created.');
        $this->admin('GET', '/api/v1/admin/servers/'.$serverId);
        self::assertSame($before, $this->data(), 'Rejected change is not saved.');
    }

    public function testAdminViewCanBeSentBackUnchanged(): void
    {
        $gameId = $this->createGame();
        $templateId = $this->createTemplate($gameId);
        $this->admin('POST', '/api/v1/admin/servers', [
            'game_id' => $gameId,
            'template_id' => $templateId,
            'name' => 'Scryde',
            'url' => 'https://example.com',
            'attributes' => [['key' => 'rates', 'value' => ['ru' => 'x5']], ['key' => 'chronicles', 'value' => 'interlude']],
        ]);
        $created = $this->data();

        $this->admin('PUT', '/api/v1/admin/servers/'.$this->intAt($created, 'id'), $created);

        self::assertResponseIsSuccessful();
        self::assertSame($created['attributes'], $this->data()['attributes']);
    }

    public function testRejectsInvalidAttributeValues(): void
    {
        $gameId = $this->createGame();
        $templateId = $this->createTemplate($gameId);

        $this->admin('POST', '/api/v1/admin/servers', [
            'game_id' => $gameId,
            'template_id' => $templateId,
            'name' => 'Scryde',
            'url' => 'https://example.com',
            'attributes' => [
                ['key' => 'chronicles', 'value' => 'classic'],
                ['key' => 'unknown', 'value' => 'x'],
            ],
            'custom_attributes' => [
                ['key' => 'rates', 'type' => 'text', 'label' => ['ru' => 'Рейты'], 'value' => ['ru' => 'x1']],
            ],
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('invalid_attributes', $this->errorCode());
        $fields = $this->violationFields();
        sort($fields);
        self::assertSame(['attributes.chronicles', 'attributes.rates', 'attributes.unknown'], $fields);
    }

    public function testRejectsTemplateOfAnotherGame(): void
    {
        $lineage = $this->createGame('lineage-2');
        $minecraft = $this->createGame('minecraft');
        $templateId = $this->createTemplate($lineage);

        $this->admin('POST', '/api/v1/admin/servers', [
            'game_id' => $minecraft,
            'template_id' => $templateId,
            'name' => 'Craft',
            'url' => 'mc.example.com:25565',
            'attributes' => [['key' => 'rates', 'value' => ['ru' => 'x1']]],
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('template_game_mismatch', $this->errorCode());
    }

    public function testUpdateDeactivateAndList(): void
    {
        $lineage = $this->createGame('lineage-2');
        $cs = $this->createGame('cs2');
        $serverId = $this->createServer($lineage, 'Scryde');
        $this->createServer($lineage, 'Asterios');
        $this->createServer($cs, 'Headshot');

        $this->admin('PUT', '/api/v1/admin/servers/'.$serverId, ['name' => 'Scryde x5', 'url' => '1.2.3.4:7777', 'online' => 900, 'likes_count' => 10, 'is_active' => false]);
        self::assertResponseIsSuccessful();
        self::assertSame(900, $this->data()['online']);
        self::assertFalse($this->data()['is_active']);

        $this->admin('GET', '/api/v1/admin/servers?game_id='.$lineage.'&search=SCRY');
        self::assertSame(['Scryde x5'], array_column($this->data(), 'name'));

        $this->admin('GET', '/api/v1/admin/servers?game_id='.$lineage.'&search=%20SCRY%20');
        self::assertSame(['Scryde x5'], array_column($this->data(), 'name'));

        $this->admin('GET', '/api/v1/admin/servers?game_id='.$lineage.'&search=%20%20');
        self::assertCount(2, $this->data());
        $this->admin('GET', '/api/v1/admin/servers?game_id='.$lineage);
        $meta = $this->json()['meta'] ?? null;
        self::assertIsArray($meta);
        self::assertSame(2, $meta['total']);
    }

    public function testServersCannotBeDeleted(): void
    {
        $serverId = $this->createServer($this->createGame());

        $this->admin('DELETE', '/api/v1/admin/servers/'.$serverId);

        self::assertResponseStatusCodeSame(405);

        $this->admin('GET', '/api/v1/admin/servers/'.$serverId);
        self::assertResponseIsSuccessful();
    }

    public function testRejectsNegativeCounters(): void
    {
        $gameId = $this->createGame();

        $this->admin('POST', '/api/v1/admin/servers', ['game_id' => $gameId, 'name' => 'S', 'url' => 'u', 'online' => -1, 'opening_date' => '2026-13-01']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['online', 'opening_date'], $this->violationFields());
    }
}
