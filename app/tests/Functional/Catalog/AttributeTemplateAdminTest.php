<?php

declare(strict_types=1);

namespace App\Tests\Functional\Catalog;

final class AttributeTemplateAdminTest extends CatalogAdminTestCase
{
    public function testCreateReturnsFieldsOrderedByPosition(): void
    {
        $gameId = $this->createGame();

        $this->admin('POST', '/api/v1/admin/attribute-templates', [
            'game_id' => $gameId,
            'name' => 'CS2',
            'fields' => [
                ['key' => 'format', 'type' => 'text', 'label' => ['ru' => 'Формат'], 'position' => 2],
                ['key' => 'mode', 'type' => 'text', 'label' => ['ru' => 'Режим'], 'position' => 1],
            ],
        ]);

        self::assertResponseStatusCodeSame(201);
        $data = $this->data();
        self::assertSame($gameId, $data['game_id']);
        self::assertIsArray($data['fields']);
        self::assertSame(['mode', 'format'], array_column($data['fields'], 'key'));
    }

    public function testRejectsInconsistentFields(): void
    {
        $gameId = $this->createGame();
        $cases = [
            'attribute_options_required' => [['key' => 'mode', 'type' => 'select', 'label' => ['ru' => 'Режим']]],
            'attribute_not_filterable' => [['key' => 'mode', 'type' => 'text', 'label' => ['ru' => 'Режим'], 'filterable' => true]],
            'duplicate_attribute_key' => [
                ['key' => 'mode', 'type' => 'text', 'label' => ['ru' => 'Режим']],
                ['key' => 'mode', 'type' => 'number', 'label' => ['ru' => 'Режим']],
            ],
            'invalid_attribute_key' => [['key' => 'Mode', 'type' => 'text', 'label' => ['ru' => 'Режим']]],
        ];

        foreach ($cases as $code => $fields) {
            $this->admin('POST', '/api/v1/admin/attribute-templates', ['game_id' => $gameId, 'name' => 'T', 'fields' => $fields]);

            self::assertResponseStatusCodeSame(422, $code);
            self::assertSame($code, $this->errorCode());
        }
    }

    public function testRejectsUnknownFieldType(): void
    {
        $gameId = $this->createGame();

        $this->admin('POST', '/api/v1/admin/attribute-templates', [
            'game_id' => $gameId,
            'name' => 'T',
            'fields' => [['key' => 'mode', 'type' => 'color', 'label' => ['ru' => 'Режим']]],
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['fields[0].type'], $this->violationFields());
    }

    public function testNullCharacterInNameOrDescriptionIsRejectedOnCreateAndUpdate(): void
    {
        $gameId = $this->createGame();
        $templateId = $this->createTemplate($gameId);
        $this->admin('GET', '/api/v1/admin/attribute-templates/'.$templateId);
        $before = $this->data();
        $this->admin('GET', '/api/v1/admin/attribute-templates?game_id='.$gameId);
        $listBefore = $this->data();

        foreach (['name', 'description'] as $field) {
            $body = ['name' => 'Шаблон', 'description' => "Первая строка\nВторая строка", 'fields' => []];
            $body[$field] = "before\0after";

            $this->admin('POST', '/api/v1/admin/attribute-templates', ['game_id' => $gameId, ...$body]);
            self::assertResponseStatusCodeSame(422, $field);
            self::assertSame('validation_failed', $this->errorCode());
            self::assertSame([$field], $this->violationFields());

            $this->admin('PUT', '/api/v1/admin/attribute-templates/'.$templateId, $body);
            self::assertResponseStatusCodeSame(422, $field);
            self::assertSame('validation_failed', $this->errorCode());
            self::assertSame([$field], $this->violationFields());
        }

        $this->admin('GET', '/api/v1/admin/attribute-templates?game_id='.$gameId);
        self::assertSame($listBefore, $this->data(), 'No template is created.');
        $this->admin('GET', '/api/v1/admin/attribute-templates/'.$templateId);
        self::assertSame($before, $this->data(), 'Rejected change is not saved.');

        $description = "Первая строка\r\n\r\nВторая строка";
        $this->admin('PUT', '/api/v1/admin/attribute-templates/'.$templateId, ['name' => 'Шаблон', 'description' => $description, 'fields' => []]);
        self::assertResponseIsSuccessful();
        self::assertSame($description, $this->data()['description']);
    }

    public function testCreateForUnknownGameReturnsNotFound(): void
    {
        $this->admin('POST', '/api/v1/admin/attribute-templates', ['game_id' => 999, 'name' => 'T', 'fields' => []]);

        self::assertResponseStatusCodeSame(404);
    }

    public function testTemplateUsedByServersCannotBeDeleted(): void
    {
        $gameId = $this->createGame();
        $usedId = $this->createTemplate($gameId);
        $unusedId = $this->createTemplate($gameId);
        $this->admin('POST', '/api/v1/admin/servers', [
            'game_id' => $gameId,
            'template_id' => $usedId,
            'name' => 'Scryde',
            'url' => 'https://example.com',
            'attributes' => [['key' => 'rates', 'value' => ['ru' => 'x5']]],
        ]);

        $this->admin('DELETE', '/api/v1/admin/attribute-templates/'.$usedId);
        self::assertResponseStatusCodeSame(409);
        self::assertSame('template_in_use', $this->errorCode());

        $this->admin('DELETE', '/api/v1/admin/attribute-templates/'.$unusedId);
        self::assertResponseStatusCodeSame(204);
    }

    public function testListFiltersByGame(): void
    {
        $lineage = $this->createGame('lineage-2');
        $minecraft = $this->createGame('minecraft');
        $this->createTemplate($lineage);
        $this->createTemplate($minecraft);

        $this->admin('GET', '/api/v1/admin/attribute-templates?game_id='.$minecraft);

        self::assertSame([$minecraft], array_column($this->data(), 'game_id'));
    }
}
