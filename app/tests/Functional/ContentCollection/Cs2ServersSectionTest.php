<?php

declare(strict_types=1);

namespace App\Tests\Functional\ContentCollection;

use App\Catalog\Application\Import\MonitoringCs2\Cs2ServerListFetcher;
use App\Catalog\Application\Import\MonitoringCs2\Cs2SourceException;
use App\Catalog\Application\Import\MonitoringCs2\Cs2SourceFailure;
use App\Tests\Functional\Catalog\CatalogAdminTestCase;
use App\Tests\Functional\Seeding\GamesBeforeT118;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Section "Серверы CS2" of the scheduled collection (T-165, П4) on saved answers of the monitoringcs2.com API, without network.
 */
final class Cs2ServersSectionTest extends CatalogAdminTestCase
{
    use GamesBeforeT118;

    private string $body = '[]';

    private ?Cs2SourceException $failure = null;

    /** @var list<int> limits the fetcher was called with */
    private array $requests = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->createGamesBeforeT118();
        $tester = new CommandTester((new Application($this->client->getKernel()))->find('app:import:games'));
        $tester->execute(['--execute' => true]);
        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $this->connection()->executeStatement("INSERT INTO content_collection_switches (code, enabled, updated_at) VALUES ('all', true, NOW()), ('servers_cs2', true, NOW())");
    }

    public function answer(int $limit): string
    {
        $this->requests[] = $limit;

        if (null !== $this->failure) {
            throw $this->failure;
        }

        return $this->body;
    }

    public function testAddsAtMostFiveNewServersPerRunAndNoDuplicatesLater(): void
    {
        $this->body = $this->servers(array_map(fn (int $number): array => $this->server($number), range(1, 7)));

        $run = $this->collect();

        self::assertSame([100], $this->requests, 'One request for the first hundred of the rating.');
        self::assertSame(['ok', 5, 2], [$run['status'], $run['added'], $run['skipped']]);
        $section = $this->section($run);
        self::assertSame(['ok', 7, ['limit' => 2]], [$section['status'], $section['received'], $section['skipped_by_reason']]);
        $items = $this->items($section);
        self::assertSame(['added', 'added', 'added', 'added', 'added', 'skipped', 'skipped'], array_column($items, 'outcome'), 'In the order of the rating.');
        $serverId = $this->serverId(1);
        self::assertSame([
            'outcome' => 'added',
            'outcome_text' => 'Добавлен',
            'reason' => null,
            'reason_text' => null,
            'title' => 'Server 1',
            'subtitle' => '91.211.0.1:27015',
            'source_url' => 'https://monitoringcs2.com/server/00000000-0000-4000-8000-000000000001',
            'source_published_at' => null,
            'entity' => ['type' => 'server', 'id' => $serverId, 'admin_path' => '/admin/servers?id='.$serverId, 'site_paths' => null],
            'note' => null,
            'attempts' => null,
            'will_retry' => null,
            'check' => null,
            'changes' => null,
            'warnings' => [],
        ], $items[0]);
        self::assertSame(['limit', 'Лимит за запуск (5) исчерпан, запись будет рассмотрена в следующий запуск', 'Server 6', null], [$items[5]['reason'], $items[5]['reason_text'], $items[5]['title'], $items[5]['entity']]);

        self::assertSame(5, $this->rows('servers', "is_active = true AND is_vip = false AND online = 0 AND url LIKE 'https://monitoringcs2.com/server/%'"));
        self::assertSame(5, $this->rows('placements', "type = 'standard' AND status = 'active' AND position IS NULL
            AND expires_at > NOW() + INTERVAL '364 days' AND expires_at < NOW() + INTERVAL '366 days'
            AND group_id = (SELECT g.id FROM server_groups g JOIN games ga ON ga.id = g.game_id WHERE ga.slug = 'cs2' AND g.code = 'new')"));

        $this->request('GET', '/api/v1/games/cs2/servers');
        self::assertSame(5, $this->at($this->json(), 'meta', 'total'), 'Visible on the site.');

        $second = $this->collect();
        self::assertSame([2, 5], [$second['added'], $second['skipped']], 'The two over the limit come with the next run.');
        self::assertSame(['already_in_catalog' => 5], $this->section($second)['skipped_by_reason']);

        $third = $this->collect();
        self::assertSame([0, 7], [$third['added'], $third['skipped']]);
        self::assertSame(7, $this->rows('servers'));
        $repeat = $this->items($this->section($third))[0];
        self::assertSame(['already_in_catalog', 'Уже в каталоге: сервер с тем же адресом ip:port', '/admin/servers?id='.$serverId], [$repeat['reason'], $repeat['reason_text'], $this->at($repeat, 'entity', 'admin_path')]);
    }

    public function testExistingServersAndPlacementsAreNotChanged(): void
    {
        $this->body = $this->servers([$this->server(1), $this->server(2)]);
        $this->collect();
        $before = $this->snapshot();

        $this->body = $this->servers([$this->server(1, ['name' => 'Renamed', 'maxPlayers' => 10]), $this->server(2), $this->server(3)]);
        $run = $this->collect();

        self::assertSame(1, $run['added']);
        $after = $this->snapshot();
        self::assertSame($before['servers'], \array_slice($after['servers'], 0, 2), 'Servers already in the catalog are not touched.');
        self::assertSame($before['placements'], \array_slice($after['placements'], 0, 2));
        self::assertCount(3, $after['servers']);
    }

    public function testServerHiddenOrMovedByAdministratorDoesNotComeBack(): void
    {
        $this->body = $this->servers([$this->server(1), $this->server(2)]);
        $this->collect();
        $hidden = $this->serverId(1);
        $moved = $this->serverId(2);
        $this->connection()->executeStatement('UPDATE servers SET is_active = false WHERE id = ?', [$hidden]);
        $this->connection()->executeStatement("UPDATE placements SET status = 'disabled' WHERE server_id = ?", [$hidden]);
        $this->connection()->executeStatement('UPDATE servers SET attribute_values = \'{"ip": {"ru": "91.211.1.200:27016"}}\' WHERE id = ?', [$moved]);

        // The source still lists both; the second one now also under another address.
        $this->body = $this->servers([$this->server(1), $this->server(2), $this->server(2, ['ip' => '91.211.0.99'])]);
        $run = $this->collect();

        self::assertSame(0, $run['added']);
        self::assertSame(2, $this->rows('servers'));
        $items = $this->items($this->section($run));
        self::assertSame(
            [['already_in_catalog', $hidden], ['already_in_catalog_source_id', $moved], ['already_in_catalog_source_id', $moved]],
            array_map(fn (array $item): array => [$item['reason'], $this->at($item, 'entity', 'id')], $items),
        );
        self::assertSame('Уже в каталоге: сервер с той же ссылкой на карточку источника (адрес мог смениться)', $items[1]['reason_text']);
    }

    public function testAtMostTwoNewModesPerRunAndTheRestComesLater(): void
    {
        $this->body = $this->servers([
            $this->server(1, ['mode' => 'Qmode One']),
            $this->server(2, ['mode' => 'Qmode One+Qmode Two']),
            $this->server(3, ['mode' => 'Qmode Three']),
            $this->server(4, ['mode' => 'PUBLIC+Qmode Two']),
        ]);

        $run = $this->collect();

        self::assertSame([3, 1], [$run['added'], $run['skipped']]);
        $skipped = $this->items($this->section($run))[2];
        self::assertSame(
            ['new_mode_limit', 'Лимит новых вариантов фильтра «Режим» за запуск (2) исчерпан, сервер будет рассмотрен в следующий запуск', true, 'Server 3'],
            [$skipped['reason'], $skipped['reason_text'], $skipped['will_retry'], $skipped['title']],
        );
        self::assertSame(['qmodeone', 'qmodetwo'], $this->newModeOptions());

        $second = $this->collect();

        self::assertSame(1, $second['added'], 'The server comes with the next run.');
        self::assertSame(['qmodeone', 'qmodethree', 'qmodetwo'], $this->newModeOptions());
    }

    public function testManualImportHasNoLimitOfNewModes(): void
    {
        $this->body = $this->servers([$this->server(1, ['mode' => 'Qmode One+Qmode Two+Qmode Three'])]);
        $container = static::getContainer();
        $container->set(Cs2ServerListFetcher::class, new class($this) implements Cs2ServerListFetcher {
            public function __construct(private readonly Cs2ServersSectionTest $test)
            {
            }

            public function fetch(int $limit): string
            {
                return $this->test->answer($limit);
            }
        });

        $tester = new CommandTester((new Application($this->client->getKernel()))->find('app:import:monitoringcs2'));
        $tester->execute(['--execute' => true]);

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::assertSame(['qmodeone', 'qmodethree', 'qmodetwo'], $this->newModeOptions());
    }

    public function testDuplicatesWithinTheAnswerAreSkipped(): void
    {
        $this->body = $this->servers([$this->server(1), $this->server(2, ['ip' => '91.211.0.1']), $this->server(1, ['ip' => '91.211.0.50'])]);

        $run = $this->collect();

        self::assertSame(1, $run['added']);
        self::assertSame(['duplicate_in_source' => 2], $this->section($run)['skipped_by_reason']);
    }

    public function testOrdinaryPlacementOfABusinessServerBlocksTheGroupButPremiumDoesNot(): void
    {
        $this->body = $this->servers([$this->server(1)]);
        $this->collect();
        $vip = $this->serverId(1);
        $this->connection()->executeStatement('UPDATE servers SET is_vip = true WHERE id = ?', [$vip]);
        $group = $this->connection()->fetchAssociative("SELECT g.* FROM server_groups g JOIN games ga ON ga.id = g.game_id WHERE ga.slug = 'cs2' AND g.code = 'new'");
        $requests = \count($this->requests);

        $this->body = $this->servers([$this->server(2)]);
        $run = $this->collect();

        self::assertSame(['ok', 0], [$run['status'], $run['added']], 'A skipped section is not an error of the run.');
        $section = $this->section($run);
        self::assertSame(['skipped', 'group_has_business_placements', 'В группе есть обычное размещение сервера бизнеса (VIP), новые серверы не добавлены, чтобы не сдвинуть его', null, []], [
            $section['status'], $section['reason'], $section['reason_text'], $section['received'], $section['items'],
        ]);
        self::assertCount($requests, $this->requests, 'The source is not requested.');
        self::assertSame(1, $this->rows('servers'));

        $this->connection()->executeStatement("UPDATE placements SET type = 'premium', position = 1 WHERE server_id = ?", [$vip]);
        $run = $this->collect();

        self::assertSame(1, $run['added'], 'Premium stays above ordinary placements, adding does not move it.');
        self::assertSame($group, $this->connection()->fetchAssociative('SELECT * FROM server_groups WHERE id = ?', [\is_array($group) ? $group['id'] : 0]), 'Group settings are not changed.');
        self::assertSame([['premium', 1]], $this->connection()->fetchAllNumeric('SELECT type, position FROM placements WHERE server_id = ?', [$vip]));
    }

    public function testSwitchedOffOrMissingGroupGetsNothing(): void
    {
        $this->body = $this->servers([$this->server(1)]);
        $this->connection()->executeStatement("UPDATE server_groups SET is_active = false WHERE code = 'new' AND game_id = (SELECT id FROM games WHERE slug = 'cs2')");

        $section = $this->section($this->collect());
        self::assertSame(['skipped', 'group_inactive', 'Группа каталога для новых серверов выключена'], [$section['status'], $section['reason'], $section['reason_text']]);

        $this->connection()->executeStatement("UPDATE server_groups SET is_active = true, code = 'renamed' WHERE code = 'new' AND game_id = (SELECT id FROM games WHERE slug = 'cs2')");
        $section = $this->section($this->collect());
        self::assertSame(['skipped', 'no_group', 'Нет группы каталога для новых серверов'], [$section['status'], $section['reason'], $section['reason_text']]);

        self::assertSame([], $this->requests);
        self::assertSame(0, $this->rows('servers'));
        self::assertSame(1, $this->rows('server_groups', "code = 'renamed' AND is_active = true"), 'The import does not change groups.');
    }

    public function testGarbageRecordsAreSkippedAndMostlyGarbageWritesNothing(): void
    {
        $this->body = $this->servers([
            $this->server(1),
            $this->server(2),
            $this->server(3, ['name' => '<script>alert(1)</script>']),
            $this->server(4, ['ip' => '10.0.0.4']),
        ]);

        $run = $this->collect();

        self::assertSame(2, $run['added'], 'Half invalid is still accepted.');
        $items = $this->items($this->section($run));
        self::assertSame(['invalid_data', null, '00000000-0000-4000-8000-000000000003', null, null], [$items[2]['reason'], $items[2]['title'], $items[2]['subtitle'], $items[2]['source_url'], $items[2]['entity']]);
        self::assertSame('Неполные или неверные данные источника: название, адрес, порт или id', $items[3]['reason_text']);

        $this->body = $this->servers([
            $this->server(5),
            $this->server(6, ['port' => 0]),
            $this->server(7, ['name' => "\u{0007}"]),
            ['id' => 'x'],
        ]);
        $run = $this->collect();

        $section = $this->section($run);
        self::assertSame(['failed', 'failed', 'source_format_changed', '3 of 4 records of the monitoringcs2.com answer are invalid.'], [$run['status'], $section['status'], $section['reason'], $section['detail']]);
        self::assertSame(2, $this->rows('servers'), 'Nothing of the broken answer is written.');
    }

    /**
     * @return iterable<string, array{string|null, Cs2SourceFailure|null, string}>
     */
    public static function brokenSources(): iterable
    {
        yield 'no answer' => [null, Cs2SourceFailure::Unavailable, 'source_unavailable'];
        yield 'HTTP error' => [null, Cs2SourceFailure::HttpError, 'source_http_error'];
        yield 'too large' => [null, Cs2SourceFailure::TooLarge, 'source_too_large'];
        yield 'not JSON' => ['<html>', null, 'source_invalid_response'];
        yield 'not a list' => ['{"servers": []}', null, 'source_invalid_response'];
        yield 'more than requested' => ['['.implode(',', array_fill(0, 101, '{}')).']', null, 'source_invalid_response'];
    }

    #[DataProvider('brokenSources')]
    public function testBrokenSourceFailsTheSectionWithoutWriting(?string $body, ?Cs2SourceFailure $failure, string $reason): void
    {
        if (null !== $body) {
            $this->body = $body;
        }
        if (null !== $failure) {
            $this->failure = new Cs2SourceException('Source failure of the test.', $failure);
        }

        $run = $this->collect();

        $section = $this->section($run);
        self::assertSame(['failed', 'failed', $reason], [$run['status'], $section['status'], $section['reason']]);
        self::assertIsString($section['detail']);
        self::assertSame(0, $this->rows('servers'));
    }

    public function testDryRunWritesNothing(): void
    {
        $this->body = $this->servers([$this->server(1), $this->server(2)]);

        $run = $this->collect(['--dry-run' => true]);

        self::assertSame([true, 2], [$run['dry_run'], $run['added']]);
        self::assertSame([null, null], array_column($this->items($this->section($run)), 'entity'));
        self::assertSame(['Был бы добавлен', 'Был бы добавлен'], array_column($this->items($this->section($run)), 'outcome_text'));
        self::assertSame(0, $this->rows('servers'));
        self::assertSame(0, $this->rows('placements'));
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array<mixed> the run as in the admin API
     */
    private function collect(array $options = []): array
    {
        // Set right before the run: a request of the test client reboots the kernel and drops replaced services.
        $container = static::getContainer();
        if (!$container->initialized(Cs2ServerListFetcher::class)) {
            $container->set(Cs2ServerListFetcher::class, new class($this) implements Cs2ServerListFetcher {
                public function __construct(private readonly Cs2ServersSectionTest $test)
                {
                }

                public function fetch(int $limit): string
                {
                    return $this->test->answer($limit);
                }
            });
        }

        // A real run is a new console process or a new worker message (the worker clears Doctrine after each message);
        // here the catalog is changed with SQL between runs of one kernel, so loaded entities are dropped.
        $container->get('doctrine.orm.entity_manager')->clear();

        $tester = new CommandTester((new Application($this->client->getKernel()))->find('app:content:collect'));
        $tester->execute(['--section' => ['servers_cs2'], '--format' => 'json', ...$options]);
        $run = json_decode($tester->getDisplay(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($run, $tester->getDisplay());

        return $run;
    }

    /**
     * @param array<mixed> $run
     *
     * @return array<mixed>
     */
    private function section(array $run): array
    {
        $section = $this->at($run, 'sections', 0);
        self::assertIsArray($section);
        self::assertSame('servers_cs2', $section['code'] ?? null);

        return $section;
    }

    /**
     * @param array<mixed> $section
     *
     * @return list<array<mixed>>
     */
    private function items(array $section): array
    {
        $items = $section['items'] ?? null;
        self::assertIsList($items);

        return array_map(static function (mixed $item): array {
            self::assertIsArray($item);

            return $item;
        }, $items);
    }

    /**
     * @param array<mixed> $data
     */
    private function at(array $data, string|int ...$path): mixed
    {
        $value = $data;
        foreach ($path as $key) {
            self::assertIsArray($value);
            self::assertArrayHasKey($key, $value);
            $value = $value[$key];
        }

        return $value;
    }

    private function serverId(int $number): int
    {
        $id = $this->connection()->fetchOne('SELECT id FROM servers WHERE url = ?', [\sprintf('https://monitoringcs2.com/server/00000000-0000-4000-8000-%012d', $number)]);
        self::assertIsInt($id);

        return $id;
    }

    /**
     * @return array{servers: list<array<string, mixed>>, placements: list<array<string, mixed>>}
     */
    private function snapshot(): array
    {
        return [
            'servers' => $this->connection()->fetchAllAssociative('SELECT * FROM servers ORDER BY id'),
            'placements' => $this->connection()->fetchAllAssociative('SELECT * FROM placements ORDER BY id'),
        ];
    }

    /**
     * @return list<string> options of the field "mode" added by the test (their values start with "qmode"), sorted
     */
    private function newModeOptions(): array
    {
        $values = $this->connection()->fetchFirstColumn(
            "SELECT o->>'value' FROM attribute_templates t, jsonb_array_elements(t.fields::jsonb) f, jsonb_array_elements(f->'options') o
                WHERE t.name = 'CS2: сервер' AND f->>'key' = 'mode' AND o->>'value' LIKE 'qmode%' ORDER BY 1",
        );

        $options = [];

        foreach ($values as $value) {
            self::assertIsString($value);
            $options[] = $value;
        }

        return $options;
    }

    private function rows(string $table, string $where = 'true'): int
    {
        $value = $this->connection()->fetchOne(\sprintf('SELECT COUNT(*) FROM %s WHERE %s', $table, $where));
        self::assertIsInt($value);

        return $value;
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
            'mode' => 'PUBLIC',
            'players' => 5,
            'maxPlayers' => 32,
            'country' => 'ru',
            'verified' => true,
        ], $override);
    }

    /**
     * @param list<mixed> $servers
     */
    private function servers(array $servers): string
    {
        return json_encode($servers, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE);
    }
}
