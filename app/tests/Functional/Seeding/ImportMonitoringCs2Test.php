<?php

declare(strict_types=1);

namespace App\Tests\Functional\Seeding;

use App\Catalog\Application\Import\MonitoringCs2\Cs2ServerListFetcher;
use App\Tests\Functional\Catalog\CatalogAdminTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;

/**
 * T-118: "app:import:monitoringcs2" on saved answers of the monitoringcs2.com API, without network.
 * Lies next to the games import: the games of app/data/games/games.json are its starting point.
 */
final class ImportMonitoringCs2Test extends CatalogAdminTestCase
{
    use GamesBeforeT118;

    private string $body = '[]';

    /** @var list<int> limits the fetcher was called with */
    private array $requests = [];

    protected function setUp(): void
    {
        parent::setUp();

        $directory = (string) static::getContainer()->getParameter('app.import_report_directory');
        (new Filesystem())->remove($directory);
        $this->createGamesBeforeT118();
        $tester = new CommandTester((new Application($this->client->getKernel()))->find('app:import:games'));
        $tester->execute(['--execute' => true]);
        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        (new Filesystem())->remove($directory);
    }

    public function answer(int $limit): string
    {
        $this->requests[] = $limit;

        return $this->body;
    }

    public function testPreviewWritesNothing(): void
    {
        $this->body = $this->servers([$this->server(1), $this->server(2)]);

        $output = $this->import([]);

        self::assertStringContainsString('Would be added: 2', $output);
        self::assertSame([100], $this->requests, 'One request with the default limit.');
        self::assertSame(0, $this->rows('servers'));
        self::assertSame(0, $this->rows('placements'));
        self::assertDirectoryDoesNotExist((string) static::getContainer()->getParameter('app.import_report_directory'));
    }

    public function testExecuteAddsVisibleServersWithoutOnline(): void
    {
        $this->body = $this->servers([
            $this->server(1, ['mode' => 'PUBLIC+BHOP', 'country' => 'ru', 'maxPlayers' => 32, 'players' => 17, 'likes' => 12, 'description' => 'Чужой текст']),
            $this->server(2, ['mode' => 'Random Skills', 'country' => 'kz', 'maxPlayers' => 64]),
        ]);

        $output = $this->import(['--execute' => true, '--limit' => '2', '--placement-days' => '30']);

        self::assertStringContainsString('Added: 2', $output);
        self::assertSame([2], $this->requests);
        self::assertSame(2, $this->rows('servers', "is_active = true AND online = 0 AND likes_count = 0 AND max_online IS NULL AND description IS NULL AND url LIKE 'https://monitoringcs2.com/server/%'"));
        self::assertSame(2, $this->rows('placements', "type = 'standard' AND status = 'active' AND expires_at > NOW() + INTERVAL '29 days' AND expires_at < NOW() + INTERVAL '31 days'
            AND group_id = (SELECT g.id FROM server_groups g JOIN games ga ON ga.id = g.game_id WHERE ga.slug = 'cs2' AND g.code = 'new')"));
        self::assertSame(1, preg_match('/Report file: (\S+)/', $output, $match));
        self::assertFileExists($match[1]);

        $this->request('GET', '/api/v1/games/cs2/catalog');
        self::assertSame(2, $this->data()['servers_total']);
        $this->request('GET', '/api/v1/games/cs2/servers?sort=name&order=asc', headers: ['Accept-Language' => 'en']);
        $meta = $this->json()['meta'] ?? null;
        self::assertIsArray($meta);
        self::assertSame(2, $meta['total'] ?? null);
        $first = $this->first();
        self::assertSame('Server 1', $first['name']);
        self::assertSame('https://monitoringcs2.com/server/00000000-0000-4000-8000-000000000001', $first['url']);
        self::assertSame(0, $first['online']);
        self::assertFalse($first['is_vip'], 'T-136: imported servers get no VIP mark.');
        $attributes = array_column(\is_array($first['attributes']) ? $first['attributes'] : [], 'value', 'key');
        self::assertSame(['ip' => '91.211.0.1:27015', 'mode' => ['public', 'bhop'], 'country' => 'ru', 'slots' => 32], $attributes);

        $this->request('GET', '/api/v1/games/cs2/filters');
        self::assertSame(['mode', 'country'], array_column($this->data(), 'key'));
    }

    public function testRepeatedRunAddsNothingAndKeepsManualServers(): void
    {
        $gameId = $this->id("SELECT id FROM games WHERE slug = 'cs2'");
        $templateId = $this->id('SELECT id FROM attribute_templates WHERE game_id = ?', [$gameId]);
        $this->admin('POST', '/api/v1/admin/servers', ['game_id' => $gameId, 'template_id' => $templateId, 'name' => 'Manual', 'url' => 'https://example.com', 'attributes' => [['key' => 'ip', 'value' => ['ru' => ' 91.211.0.3:27015 ']]]]);
        self::assertResponseStatusCodeSame(201);
        $manual = $this->connection()->fetchAssociative("SELECT * FROM servers WHERE name = 'Manual'");

        $this->body = $this->servers([$this->server(1), $this->server(2), $this->server(3), $this->server(4, ['ip' => '91.211.0.1'])]);
        $output = $this->import(['--execute' => true]);

        self::assertStringContainsString('Added: 2', $output);
        self::assertStringContainsString('already_in_catalog: 1', $output);
        self::assertStringContainsString('duplicate_in_source: 1', $output);
        self::assertSame($manual, $this->connection()->fetchAssociative("SELECT * FROM servers WHERE name = 'Manual'"), 'A server added by hand is not changed.');
        self::assertSame(['Manual'], $this->connection()->fetchFirstColumn('SELECT name FROM servers WHERE is_vip = true'), 'T-136: only the server added by hand is VIP.');

        $repeat = $this->import(['--execute' => true]);
        self::assertStringContainsString('Added: 0', $repeat);
        self::assertStringContainsString('Nothing was added', $repeat);
        self::assertSame(3, $this->rows('servers'));
    }

    public function testForeignDataIsChecked(): void
    {
        $this->body = $this->servers([
            $this->server(1, ['name' => "  Bad\u{0007}\n  name  "]),
            $this->server(2, ['ip' => '10.0.0.1']),
            $this->server(3, ['ip' => '127.0.0.1']),
            $this->server(4, ['port' => 70000]),
            $this->server(5, ['port' => '27015']),
            $this->server(6, ['name' => str_repeat('x', 256)]),
            $this->server(7, ['name' => " \t "]),
            ['id' => 'not-a-uuid', 'name' => 'X', 'ip' => '91.211.0.9', 'port' => 27015],
            'not an object',
            $this->server(10, ['mode' => ['PUBLIC'], 'country' => 'RUS', 'maxPlayers' => 100000]),
            $this->server(11, ['mode' => 'Hide&Seek', 'country' => 'zz']),
            $this->server(12, ['name' => '<b>Bold</b> server']),
            $this->server(13, ['name' => '<script>alert(1)</script>']),
        ]);

        $output = $this->import(['--execute' => true]);

        self::assertStringContainsString('Added: 3', $output);
        self::assertStringContainsString('invalid_data: 10', $output, 'T-165: markup in a name makes the server invalid.');
        self::assertStringContainsString('unknown country code "zz"', $output);
        self::assertStringContainsString('New options of "mode": hide-seek', $output);
        self::assertSame('Bad name', $this->connection()->fetchOne("SELECT name FROM servers WHERE url LIKE '%0001'"), 'Control characters and repeated spaces removed.');
        self::assertSame('{"ip": {"ru": "91.211.0.10:27015"}}', $this->connection()->fetchOne("SELECT attribute_values FROM servers WHERE url LIKE '%0010'"), 'Wrong mode, country and slots are dropped.');
        self::assertSame(['Hide&Seek', 'Hide&Seek'], $this->option('mode', 'hide-seek'));
    }

    public function testSourceTextIsNotReadAsConsoleFormatting(): void
    {
        $this->body = $this->servers([
            $this->server(1, ['name' => '<info>Tag</info> server']),
            $this->server(2, ['mode' => '<error>X</error>+PUBLIC', 'country' => 'zz']),
        ]);

        $output = $this->import([]);

        self::assertStringContainsString('Would be added: 1', $output);
        self::assertStringContainsString('invalid_data: 1', $output, 'T-165: a name with markup is not taken at all.');
        self::assertStringNotContainsString('New options', $output, 'T-165: a mode with markup is dropped, the known one stays.');
        self::assertStringNotContainsString('<error>', $output);
    }

    public function testWarningNamesTheServersThatLeaveTheBlock(): void
    {
        $this->connection()->executeStatement("UPDATE server_groups SET servers_limit = 3, sort_mode = 'created_at' WHERE code = 'new' AND game_id = (SELECT id FROM games WHERE slug = 'cs2')");
        static::getContainer()->get('doctrine.orm.entity_manager')->clear();
        $this->body = $this->servers([$this->server(1), $this->server(2)]);
        $this->import(['--execute' => true]);
        $this->body = $this->servers([$this->server(3), $this->server(4), $this->server(5)]);

        $output = preg_replace('/\s+/', ' ', $this->import([])) ?? '';

        // T-165 (С9): newest first, so the added servers enter the block and the older ones leave it.
        self::assertStringContainsString('Group "new" shows 3 servers, newest first: the added servers push 2 older one(s) out of its block', $output);
    }

    public function testNewCountryGetsItsNameAndNewOptionsAreLimited(): void
    {
        $servers = [$this->server(1, ['country' => 'fr'])];
        for ($i = 2; $i <= 23; ++$i) {
            $servers[] = $this->server($i, ['mode' => 'Mode '.$i]);
        }
        $this->body = $this->servers($servers);

        $output = $this->import(['--execute' => true]);

        self::assertSame(['Франция', 'France'], $this->option('country', 'fr'));
        self::assertStringContainsString('the limit of 20 new options is reached', preg_replace('/\s+/', ' ', $output) ?? '');
        self::assertSame(23, $this->rows('servers'), 'Servers over the limit are added without the new value.');
        self::assertSame(3, $this->rows('servers', "NOT jsonb_exists(attribute_values, 'mode')"), 'Country fr and 19 modes fit into the limit.');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function brokenAnswers(): iterable
    {
        yield 'not JSON' => ['<html>', 'is not JSON'];
        yield 'object' => ['{"servers": []}', 'is not a list'];
        yield 'too many' => ['['.implode(',', array_fill(0, 3, '{}')).']', 'more than the requested 2'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('brokenAnswers')]
    public function testBrokenAnswerWritesNothing(string $body, string $error): void
    {
        $this->body = $body;

        $tester = $this->tester(['--execute' => true, '--limit' => '2']);

        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString($error, $tester->getDisplay());
        self::assertSame(0, $this->rows('servers'));
    }

    public function testTemplateWithoutContractFieldsIsRejected(): void
    {
        $this->connection()->executeStatement("UPDATE attribute_templates SET fields = '[]' WHERE name = 'CS2: сервер'");
        static::getContainer()->get('doctrine.orm.entity_manager')->clear();
        $this->body = $this->servers([$this->server(1)]);

        $tester = $this->tester(['--execute' => true]);

        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString('apply the migrations first', $tester->getDisplay());
        self::assertSame([], $this->requests, 'The source is not requested.');
    }

    public function testWrongOptionsAreRejected(): void
    {
        foreach (['0', '501', 'x'] as $limit) {
            self::assertSame(2, $this->tester(['--limit' => $limit])->getStatusCode(), $limit);
        }
        self::assertSame(2, $this->tester(['--placement-days' => '0'])->getStatusCode());
        self::assertSame([], $this->requests);
    }

    /**
     * @param array<string, mixed> $override
     *
     * @return array<string, mixed>
     */
    private function server(int $number, array $override = []): array
    {
        return array_replace([
            'id' => \sprintf('00000000-0000-4000-8000-%012d', $number),
            'name' => 'Server '.$number,
            'ip' => '91.211.0.'.$number,
            'port' => 27015,
            'map' => 'de_mirage',
            'mode' => 'PUBLIC',
            'players' => 5,
            'bots' => 0,
            'maxPlayers' => 32,
            'country' => 'ru',
            'ping' => 20,
            'online' => true,
            'likes' => 3,
            'verified' => false,
            'boost' => 0,
            'highlight' => '',
        ], $override);
    }

    /**
     * @param list<mixed> $servers
     */
    private function servers(array $servers): string
    {
        return json_encode($servers, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param array<string, mixed> $options
     */
    private function tester(array $options): CommandTester
    {
        // Set right before the run: a request of the test client reboots the kernel and drops replaced services.
        // An initialized fetcher can only be the replacement set here, the real one is never created by the test.
        $container = static::getContainer();
        if (!$container->initialized(Cs2ServerListFetcher::class)) {
            $container->set(Cs2ServerListFetcher::class, new class($this) implements Cs2ServerListFetcher {
                public function __construct(private readonly ImportMonitoringCs2Test $test)
                {
                }

                public function fetch(int $limit): string
                {
                    return $this->test->answer($limit);
                }
            });
        }
        $tester = new CommandTester((new Application($this->client->getKernel()))->find('app:import:monitoringcs2'));
        $tester->execute($options);

        return $tester;
    }

    /**
     * @param array<string, mixed> $options
     */
    private function import(array $options): string
    {
        $requests = \count($this->requests);
        $tester = $this->tester($options);
        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::assertCount($requests + 1, $this->requests, 'The answer came from the test, not from the network.');

        return $tester->getDisplay();
    }

    /**
     * @return list<string> Russian and English label of the option
     */
    private function option(string $field, string $value): array
    {
        $json = $this->connection()->fetchOne("SELECT fields FROM attribute_templates WHERE name = 'CS2: сервер'");
        self::assertIsString($json);
        $fields = json_decode($json, true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($fields);
        foreach ($fields as $item) {
            if (\is_array($item) && $field === $item['key'] && \is_array($item['options'])) {
                foreach ($item['options'] as $option) {
                    if (\is_array($option) && $value === $option['value'] && \is_array($option['label'])) {
                        self::assertIsString($option['label']['ru']);
                        self::assertIsString($option['label']['en']);

                        return [$option['label']['ru'], $option['label']['en']];
                    }
                }
            }
        }

        self::fail(\sprintf('No option %s of %s.', $value, $field));
    }

    /**
     * @param list<int|string> $params
     */
    private function id(string $sql, array $params = []): int
    {
        $id = $this->connection()->fetchOne($sql, $params);
        self::assertIsInt($id);

        return $id;
    }

    private function rows(string $table, string $where = 'true'): int
    {
        $value = $this->connection()->fetchOne(\sprintf('SELECT COUNT(*) FROM %s WHERE %s', $table, $where));
        self::assertIsScalar($value);

        return (int) $value;
    }
}
