<?php

declare(strict_types=1);

namespace App\Tests\Functional\Catalog;

use PHPUnit\Framework\Attributes\DataProvider;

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
            'opening_time' => '21:00',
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
        self::assertSame('21:00', $server['opening_time']);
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

    public function testEmptyOpeningDateIsRejected(): void
    {
        $gameId = $this->createGame();

        $this->admin('POST', '/api/v1/admin/servers', ['game_id' => $gameId, 'name' => 'S', 'url' => 'u', 'opening_date' => '', 'opening_time' => '13:00']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('validation_failed', $this->errorCode());
        self::assertSame(['opening_date'], $this->violationFields());
    }

    public function testRejectsNegativeCounters(): void
    {
        $gameId = $this->createGame();

        $this->admin('POST', '/api/v1/admin/servers', ['game_id' => $gameId, 'name' => 'S', 'url' => 'u', 'online' => -1, 'opening_date' => '2026-13-01', 'opening_time' => '10:00']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['online', 'opening_date'], $this->violationFields());
    }

    public function testOpeningTimeIsSavedReturnedAndCanBeSentBack(): void
    {
        $gameId = $this->createGame();

        $this->admin('POST', '/api/v1/admin/servers', ['game_id' => $gameId, 'name' => 'Scryde', 'url' => 'https://example.com', 'opening_date' => '2026-12-18', 'opening_time' => '00:05']);
        self::assertResponseStatusCodeSame(201);
        $created = $this->data();
        self::assertSame(['2026-12-18', '00:05'], [$created['opening_date'], $created['opening_time']]);

        $this->admin('PUT', '/api/v1/admin/servers/'.$this->intAt($created, 'id'), ['opening_time' => '23:59'] + $created);
        self::assertResponseIsSuccessful();

        $this->admin('GET', '/api/v1/admin/servers/'.$this->intAt($created, 'id'));
        self::assertSame(['2026-12-18', '23:59'], [$this->data()['opening_date'], $this->data()['opening_time']]);

        $this->admin('PUT', '/api/v1/admin/servers/'.$this->intAt($created, 'id'), ['opening_date' => null, 'opening_time' => null] + $created);
        self::assertResponseIsSuccessful();
        self::assertSame([null, null], [$this->data()['opening_date'], $this->data()['opening_time']]);
    }

    public function testOpeningDateRequiresTimeOnCreateAndUpdate(): void
    {
        $gameId = $this->createGame();
        $serverId = $this->createServer($gameId);

        $this->admin('POST', '/api/v1/admin/servers', ['game_id' => $gameId, 'name' => 'S', 'url' => 'u', 'opening_date' => '2026-12-18']);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('validation_failed', $this->errorCode());
        self::assertSame([['field' => 'opening_time', 'message' => 'This value should not be blank.']], $this->violations());

        $this->admin('PUT', '/api/v1/admin/servers/'.$serverId, ['name' => 'S', 'url' => 'u', 'opening_date' => '2026-12-18', 'opening_time' => null]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['opening_time'], $this->violationFields());

        $this->admin('PUT', '/api/v1/admin/servers/'.$serverId, ['name' => 'S', 'url' => 'u', 'opening_time' => '13:00']);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['opening_date'], $this->violationFields());

        $this->admin('GET', '/api/v1/admin/servers?game_id='.$gameId);
        self::assertSame(['Scryde'], array_column($this->data(), 'name'), 'No server is created.');
        $this->admin('GET', '/api/v1/admin/servers/'.$serverId);
        self::assertSame([null, null], [$this->data()['opening_date'], $this->data()['opening_time']], 'Rejected change is not saved.');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidOpeningTimes(): iterable
    {
        yield 'one-digit hour' => ['9:00'];
        yield 'hour 24' => ['24:00'];
        yield 'minute 60' => ['12:60'];
        yield 'with seconds' => ['13:00:00'];
        yield 'empty' => [''];
        yield 'blank' => [' '];
    }

    #[DataProvider('invalidOpeningTimes')]
    public function testRejectsInvalidOpeningTime(string $openingTime): void
    {
        $gameId = $this->createGame();

        $this->admin('POST', '/api/v1/admin/servers', ['game_id' => $gameId, 'name' => 'S', 'url' => 'u', 'opening_date' => '2026-12-18', 'opening_time' => $openingTime]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('validation_failed', $this->errorCode());
        self::assertSame(['opening_time'], array_values(array_unique($this->violationFields())));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function forbiddenUrls(): iterable
    {
        yield 'javascript' => ['javascript:alert(1)'];
        yield 'javascript upper case' => ['JAVASCRIPT:alert(1)'];
        yield 'javascript mixed case' => ['JaVaScRiPt:alert(1)'];
        yield 'javascript with slashes' => ['javascript://example.com/%0Aalert(1)'];
        yield 'javascript after spaces' => ['   javascript:alert(1)'];
        yield 'javascript after control character' => ["\x01javascript:alert(1)"];
        yield 'javascript after tab' => ["\tjavascript:alert(1)"];
        yield 'javascript with tab inside' => ["java\tscript:alert(1)"];
        yield 'javascript with line break inside' => ["java\nscript:alert(1)"];
        yield 'javascript without digits port' => ['javascript:1'];
        yield 'data' => ['data:text/html,<script>alert(1)</script>'];
        yield 'data upper case' => ['DATA:text/html;base64,PHNjcmlwdD4='];
        yield 'vbscript' => ['vbscript:msgbox(1)'];
        yield 'file' => ['file:///etc/passwd'];
        yield 'ftp' => ['ftp://example.com'];
        yield 'scheme without slashes' => ['mailto:a@example.com'];
        yield 'protocol-relative' => ['//evil.example'];
        yield 'protocol-relative with path' => ['//evil.example/path?a=1'];
        yield 'protocol-relative after spaces' => ['   //evil.example'];
        yield 'protocol-relative after control character' => ["\x01//evil.example"];
        yield 'protocol-relative with tab inside' => ["/\t/evil.example"];
        yield 'protocol-relative with line break inside' => ["/\n/evil.example"];
        yield 'double backslash' => ['\\\\evil.example'];
        yield 'slash and backslash' => ['/\\evil.example'];
        yield 'backslash and slash' => ['\\/evil.example'];
    }

    #[DataProvider('forbiddenUrls')]
    public function testRejectsForbiddenUrlSchemeOnCreateAndUpdate(string $url): void
    {
        $gameId = $this->createGame();
        $serverId = $this->createServer($gameId, 'Scryde');
        $this->admin('GET', '/api/v1/admin/servers/'.$serverId);
        $before = $this->data();

        $this->admin('POST', '/api/v1/admin/servers', ['game_id' => $gameId, 'name' => 'Other', 'url' => $url]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('validation_failed', $this->errorCode());
        self::assertSame(['url'], $this->violationFields());

        $this->admin('PUT', '/api/v1/admin/servers/'.$serverId, ['name' => 'Scryde', 'url' => $url]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('validation_failed', $this->errorCode());
        self::assertSame(['url'], $this->violationFields());

        $this->admin('GET', '/api/v1/admin/servers?game_id='.$gameId);
        self::assertSame(['Scryde'], array_column($this->data(), 'name'), 'No server is created.');
        $this->admin('GET', '/api/v1/admin/servers/'.$serverId);
        self::assertSame($before, $this->data(), 'Rejected change is not saved.');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function allowedUrls(): iterable
    {
        yield 'https' => ['https://example.com/path?a=1', 'https://example.com/path?a=1'];
        yield 'http' => ['http://example.com', 'http://example.com'];
        yield 'https upper case' => ['HTTPS://Example.com', 'HTTPS://Example.com'];
        yield 'surrounding spaces' => ['  https://example.com  ', 'https://example.com'];
        yield 'host with port' => ['mc.example.com:25565', 'mc.example.com:25565'];
        yield 'ip with port' => ['1.2.3.4:7777', '1.2.3.4:7777'];
        yield 'host with port and path' => ['mc.example.com:25565/info', 'mc.example.com:25565/info'];
        yield 'host without scheme' => ['example.com', 'example.com'];
        yield 'host with path and slashes inside' => ['example.com//path', 'example.com//path'];
        yield 'single slash path' => ['/path/x', '/path/x'];
    }

    #[DataProvider('allowedUrls')]
    public function testAcceptsHttpAndHttpsUrlOnCreateAndUpdate(string $url, string $saved): void
    {
        $gameId = $this->createGame();

        $this->admin('POST', '/api/v1/admin/servers', ['game_id' => $gameId, 'name' => 'Scryde', 'url' => $url]);
        self::assertResponseStatusCodeSame(201);
        self::assertSame($saved, $this->data()['url']);
        $serverId = $this->intAt($this->data(), 'id');

        $this->admin('PUT', '/api/v1/admin/servers/'.$serverId, ['name' => 'Scryde', 'url' => $url]);
        self::assertResponseIsSuccessful();
        self::assertSame($saved, $this->data()['url']);
    }

    /**
     * @return list<mixed>
     */
    private function violations(): array
    {
        $json = $this->json();
        self::assertIsArray($json['error'] ?? null);
        self::assertIsArray($json['error']['violations'] ?? null);

        return array_values($json['error']['violations']);
    }
}
