<?php

declare(strict_types=1);

namespace App\Tests\Functional\Catalog;

use App\Admin\Application\CreateAdmin;
use App\Admin\Domain\Model\AdminRole;
use App\Tests\Functional\ApiTestCase;

abstract class CatalogAdminTestCase extends ApiTestCase
{
    protected string $adminToken;

    protected function setUp(): void
    {
        parent::setUp();

        static::getContainer()->get(CreateAdmin::class)->create('editor@example.com', 'admin-password', AdminRole::Editor);
        $this->request('POST', '/api/v1/admin/auth/login', ['email' => 'editor@example.com', 'password' => 'admin-password']);
        $this->adminToken = $this->stringAt($this->data(), 'access_token');
    }

    /**
     * @param array<mixed> $body
     */
    protected function admin(string $method, string $uri, array $body = []): void
    {
        $this->request($method, $uri, $body, $this->adminToken);
    }

    /**
     * Token of an account with the administrator role (the default test account is an editor).
     */
    protected function administratorToken(string $email = 'root@example.com'): string
    {
        static::getContainer()->get(CreateAdmin::class)->create($email, 'admin-password', AdminRole::Administrator);
        $this->request('POST', '/api/v1/admin/auth/login', ['email' => $email, 'password' => 'admin-password']);
        self::assertResponseIsSuccessful();

        return $this->stringAt($this->data(), 'access_token');
    }

    protected function userToken(string $email): string
    {
        $this->request('POST', '/api/v1/auth/register', ['email' => $email, 'password' => 'player-password']);
        $this->request('POST', '/api/v1/auth/login', ['email' => $email, 'password' => 'player-password']);
        self::assertResponseIsSuccessful();

        return $this->stringAt($this->data(), 'access_token');
    }

    /**
     * @return array<mixed>
     */
    protected function data(): array
    {
        $json = $this->json();
        self::assertIsArray($json['data'] ?? null, (string) $this->client->getResponse()->getContent());

        return $json['data'];
    }

    /**
     * First item of a list response.
     *
     * @return array<mixed>
     */
    protected function first(): array
    {
        $first = $this->data()[0] ?? null;
        self::assertIsArray($first);

        return $first;
    }

    /**
     * @param array<mixed> $data
     */
    protected function intAt(array $data, string $key): int
    {
        self::assertIsInt($data[$key] ?? null);

        return $data[$key];
    }

    /**
     * @param array<mixed> $data
     */
    protected function stringAt(array $data, string $key): string
    {
        self::assertIsString($data[$key] ?? null);

        return $data[$key];
    }

    /**
     * @return list<string>
     */
    protected function violationFields(): array
    {
        $json = $this->json();
        self::assertIsArray($json['error'] ?? null);
        self::assertIsArray($json['error']['violations'] ?? null);

        return array_values(array_map(static fn (mixed $violation): string => \is_array($violation) && \is_string($violation['field'] ?? null) ? $violation['field'] : '', $json['error']['violations']));
    }

    /**
     * @return list<array{string, string}> field and message of each violation
     */
    protected function violationMessages(): array
    {
        $json = $this->json();
        self::assertIsArray($json['error'] ?? null);
        self::assertIsList($json['error']['violations'] ?? null);
        $result = [];

        foreach ($json['error']['violations'] as $violation) {
            self::assertIsArray($violation);
            self::assertIsString($violation['field'] ?? null);
            self::assertIsString($violation['message'] ?? null);
            $result[] = [$violation['field'], $violation['message']];
        }

        return $result;
    }

    /**
     * Deprecations of the loose date parser of symfony/serializer raised while the requests run (T-144).
     *
     * @param callable(): void $requests
     *
     * @return list<string>
     */
    protected function looseDateParseDeprecations(callable $requests): array
    {
        $deprecations = [];
        set_error_handler(static function (int $level, string $message) use (&$deprecations): bool {
            if (str_contains($message, 'using the loose constructor is deprecated')) {
                $deprecations[] = $message;
            }

            return true;
        }, \E_USER_DEPRECATED);

        try {
            $requests();
        } finally {
            restore_error_handler();
        }

        return $deprecations;
    }

    protected function createGame(string $slug = 'lineage-2'): int
    {
        $this->admin('POST', '/api/v1/admin/games', ['slug' => $slug, 'name' => ['ru' => 'Lineage 2', 'en' => 'Lineage 2']]);
        self::assertResponseStatusCodeSame(201);

        return $this->intAt($this->data(), 'id');
    }

    /**
     * Lineage 2 template: rates (text, required), chronicles (select, filterable), modes (multi_select, filterable).
     */
    protected function createTemplate(int $gameId): int
    {
        $this->admin('POST', '/api/v1/admin/attribute-templates', [
            'game_id' => $gameId,
            'name' => 'Lineage 2',
            'fields' => [
                ['key' => 'rates', 'type' => 'text', 'label' => ['ru' => 'Рейты', 'en' => 'Rates'], 'required' => true, 'position' => 1],
                [
                    'key' => 'chronicles',
                    'type' => 'select',
                    'label' => ['ru' => 'Хроники', 'en' => 'Chronicles'],
                    'filterable' => true,
                    'position' => 2,
                    'options' => [
                        ['value' => 'high-five', 'label' => ['ru' => 'High Five']],
                        ['value' => 'interlude', 'label' => ['ru' => 'Interlude']],
                    ],
                ],
                [
                    'key' => 'modes',
                    'type' => 'multi_select',
                    'label' => ['ru' => 'Режимы'],
                    'filterable' => true,
                    'position' => 3,
                    'options' => [
                        ['value' => 'pvp', 'label' => ['ru' => 'PvP']],
                        ['value' => 'pve', 'label' => ['ru' => 'PvE']],
                    ],
                ],
            ],
        ]);
        self::assertResponseStatusCodeSame(201);

        return $this->intAt($this->data(), 'id');
    }

    protected function createServer(int $gameId, string $name = 'Scryde'): int
    {
        $this->admin('POST', '/api/v1/admin/servers', ['game_id' => $gameId, 'name' => $name, 'url' => 'https://example.com']);
        self::assertResponseStatusCodeSame(201);

        return $this->intAt($this->data(), 'id');
    }

    /**
     * A media library record without a stored file: enough where only its data and URL matter.
     */
    protected function createMediaFile(string $mimeType = 'image/png', int $width = 1200, int $height = 630): int
    {
        $id = $this->connection()->fetchOne(
            'INSERT INTO media_files (path, mime_type, size, width, height, created_at) VALUES (?, ?, 1000, ?, ?, NOW()) RETURNING id',
            [bin2hex(random_bytes(8)).'.img', $mimeType, $width, $height],
        );
        self::assertIsInt($id);

        return $id;
    }

    protected function mediaUrl(int $id): string
    {
        $this->admin('GET', '/api/v1/admin/media/'.$id);
        self::assertResponseIsSuccessful();

        return $this->stringAt($this->data(), 'url');
    }

    protected function createGroup(int $gameId, string $code = 'upcoming'): int
    {
        $this->admin('POST', '/api/v1/admin/server-groups', ['game_id' => $gameId, 'code' => $code, 'title' => ['ru' => 'Скоро откроются']]);
        self::assertResponseStatusCodeSame(201);

        return $this->intAt($this->data(), 'id');
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    protected function placementBody(int $serverId, int $groupId, array $overrides = []): array
    {
        return array_replace([
            'server_id' => $serverId,
            'group_id' => $groupId,
            'type' => 'standard',
            'starts_at' => (new \DateTimeImmutable('-1 day'))->format(\DATE_ATOM),
            'expires_at' => (new \DateTimeImmutable('+30 days'))->format(\DATE_ATOM),
        ], $overrides);
    }
}
