<?php

declare(strict_types=1);

namespace App\Tests\Functional\Catalog;

use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * T-140: "app:season-card:update" moves the season card to the announced opening and changes nothing else.
 */
final class UpdateSeasonCardTest extends CatalogAdminTestCase
{
    /** @var list<string> */
    private array $files = [];

    private int $game;

    private int $group;

    private int $server;

    protected function setUp(): void
    {
        parent::setUp();

        $this->game = $this->createGame('diablo-4');
        $this->group = $this->cardsGroup($this->game, 'diablo_4_season');
        $this->server = $this->card($this->game, 'Diablo IV');
        $this->admin('POST', '/api/v1/admin/placements', $this->placementBody($this->server, $this->group));
        self::assertResponseStatusCodeSame(201);
        $this->connection()->executeStatement("UPDATE servers SET updated_at = '2026-06-01 00:00:00'");
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }

        parent::tearDown();
    }

    public function testDryRunShowsBeforeAndAfterAndWritesNothing(): void
    {
        $before = $this->snapshot();

        $report = $this->jsonUpdate([$this->change()], ['--dry-run' => true]);

        self::assertSame([
            'dry_run' => true,
            'cards' => [[
                'game' => 'diablo-4',
                'group' => 'diablo_4_season',
                'server_id' => $this->server,
                'result' => 'updated',
                'before' => ['opening_date' => '2026-12-01', 'opening_time' => '20:30', 'description' => ['🔥 Сезон 11', '🔥 Season 11']],
                'after' => ['opening_date' => '2027-03-02', 'opening_time' => '22:00', 'description' => ['🔥 Сезон 12', '🔥 Season 12']],
                'warnings' => [],
            ]],
        ], $report);
        self::assertSame($before, $this->snapshot());

        $text = $this->runUpdate([$this->change()], ['--dry-run' => true]);
        self::assertSame(Command::SUCCESS, $text->getStatusCode());
        self::assertStringContainsString('diablo-4 / diablo_4_season, server '.$this->server.': updated', $text->getDisplay());
        self::assertStringContainsString('opening_date: 2026-12-01 → 2027-03-02', $text->getDisplay());
        self::assertStringContainsString('opening_time: 20:30 → 22:00', $text->getDisplay());
        self::assertStringContainsString('description: changed', $text->getDisplay());
        self::assertStringContainsString('Dry run: nothing was written', $text->getDisplay());
        self::assertSame($before, $this->snapshot());
    }

    public function testChangesOnlyTheDateTimeAndDescriptionAndRepeatedRunChangesNothing(): void
    {
        $this->request('GET', '/api/v1/games/diablo-4/catalog', headers: ['Accept-Language' => 'en']);
        self::assertSame('2026-12-01', $this->cardOnTheSite()['opening_date'], 'The catalog is cached before the update.');
        $untouched = $this->connection()->fetchAssociative('SELECT name, url, is_active, is_vip, likes_count, logo_id, template_id, attribute_values, custom_attributes FROM servers WHERE id = ?', [$this->server]);
        $placements = $this->connection()->fetchAllAssociative('SELECT * FROM placements ORDER BY id');
        $groups = $this->connection()->fetchAllAssociative('SELECT * FROM server_groups ORDER BY id');

        $report = $this->jsonUpdate([$this->change()]);

        self::assertFalse($report['dry_run']);
        self::assertSame('updated', $report['cards'][0]['result']);
        self::assertSame(
            ['opening_date' => '2027-03-02', 'opening_time' => '22:00:00', 'ru' => '🔥 Сезон 12', 'en' => '🔥 Season 12'],
            $this->connection()->fetchAssociative("SELECT opening_date, opening_time, description->>'ru' AS ru, description->>'en' AS en FROM servers WHERE id = ?", [$this->server]),
        );
        self::assertSame($untouched, $this->connection()->fetchAssociative('SELECT name, url, is_active, is_vip, likes_count, logo_id, template_id, attribute_values, custom_attributes FROM servers WHERE id = ?', [$this->server]));
        self::assertSame($placements, $this->connection()->fetchAllAssociative('SELECT * FROM placements ORDER BY id'));
        self::assertSame($groups, $this->connection()->fetchAllAssociative('SELECT * FROM server_groups ORDER BY id'));

        $this->request('GET', '/api/v1/games/diablo-4/catalog', headers: ['Accept-Language' => 'en']);
        $card = $this->cardOnTheSite();
        self::assertSame(['2027-03-02', '22:00', '🔥 Season 12', 'Diablo IV'], [$card['opening_date'], $card['opening_time'], $card['description'], $card['name']], 'The cache of the game is dropped.');

        $this->connection()->executeStatement("UPDATE servers SET updated_at = '2026-06-01 00:00:00'");
        $before = $this->snapshot();

        $again = $this->jsonUpdate([$this->change()]);
        self::assertSame('unchanged', $again['cards'][0]['result']);
        self::assertSame($again['cards'][0]['before'], $again['cards'][0]['after']);
        self::assertSame($before, $this->snapshot(), 'The same data writes nothing: updated_at stays.');

        $text = $this->runUpdate([$this->change()]);
        self::assertStringContainsString('server '.$this->server.': unchanged', $text->getDisplay());
        self::assertStringContainsString('opening_date: 2027-03-02 (unchanged)', $text->getDisplay());
        self::assertSame($before, $this->snapshot());
    }

    public function testWithoutDescriptionTheTextStays(): void
    {
        $change = $this->change();
        unset($change['description']);

        $report = $this->jsonUpdate([$change]);

        self::assertSame(['🔥 Сезон 11', '🔥 Season 11'], $report['cards'][0]['after']['description']);
        self::assertSame(
            ['ru' => '🔥 Сезон 11', 'en' => '🔥 Season 11'],
            $this->connection()->fetchAssociative("SELECT description->>'ru' AS ru, description->>'en' AS en FROM servers WHERE id = ?", [$this->server]),
        );
        self::assertSame('2027-03-02', $this->connection()->fetchOne('SELECT opening_date FROM servers WHERE id = ?', [$this->server]));

        $sameMoment = $this->jsonUpdate([['game' => 'diablo-4', 'group' => 'diablo_4_season', 'opening_date' => '2027-03-02', 'opening_time' => '22:00']]);
        self::assertSame('unchanged', $sameMoment['cards'][0]['result']);
    }

    public function testCardHiddenOnTheSiteIsChangedWithWarnings(): void
    {
        $this->connection()->executeStatement("UPDATE placements SET status = 'disabled'");
        $this->connection()->executeStatement('UPDATE server_groups SET is_active = false');
        $this->connection()->executeStatement('UPDATE servers SET is_active = false');
        $this->connection()->executeStatement('UPDATE games SET is_active = false');

        $report = $this->jsonUpdate([$this->change()], ['--dry-run' => true]);
        self::assertSame(['placement_not_current', 'group_inactive', 'card_inactive', 'game_inactive'], $report['cards'][0]['warnings']);
        self::assertSame('2026-12-01', $report['cards'][0]['before']['opening_date'], 'A dry run reads a hidden card.');

        $text = $this->runUpdate([$this->change()]);
        self::assertSame(Command::SUCCESS, $text->getStatusCode());
        self::assertStringContainsString('warning: placement_not_current', $text->getDisplay());
        self::assertSame('2027-03-02', $this->connection()->fetchOne('SELECT opening_date FROM servers WHERE id = ?', [$this->server]));
    }

    public function testExpiredPlacementIsAWarning(): void
    {
        $this->connection()->executeStatement("UPDATE placements SET starts_at = NOW() - INTERVAL '10 days', expires_at = NOW() - INTERVAL '1 day'");

        $report = $this->jsonUpdate([$this->change()], ['--dry-run' => true]);

        self::assertSame(['placement_not_current'], $report['cards'][0]['warnings']);
    }

    public function testErrorInOneCardWritesNoCard(): void
    {
        $other = $this->createGame('last-epoch');
        $otherGroup = $this->cardsGroup($other, 'last_epoch_season');
        $this->admin('POST', '/api/v1/admin/placements', $this->placementBody($this->card($other, 'Last Epoch'), $otherGroup));
        $before = $this->snapshot();

        $tester = $this->runUpdate([$this->change(), ['game' => 'last-epoch', 'group' => 'nope', 'opening_date' => '2027-01-01', 'opening_time' => '19:00']]);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('Card 2 (last-epoch, nope): the game has no group "nope".', $tester->getDisplay());
        self::assertSame($before, $this->snapshot());

        $both = $this->jsonUpdate([$this->change(), ['game' => 'last-epoch', 'group' => 'last_epoch_season', 'opening_date' => '2027-01-01', 'opening_time' => '19:00']]);
        self::assertSame(['updated', 'updated'], array_column($both['cards'], 'result'));
    }

    /**
     * @param array<string, mixed> $change
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('wrongCards')]
    public function testWrongCardIsRejected(array $change, string $error): void
    {
        $listGroup = $this->createGroup($this->game, 'upcoming');
        $this->admin('POST', '/api/v1/admin/placements', $this->placementBody($this->createServer($this->game, 'Other'), $listGroup));
        $this->cardsGroup($this->game, 'empty_cards');
        $twoCards = $this->cardsGroup($this->game, 'two_cards');
        $this->admin('POST', '/api/v1/admin/placements', $this->placementBody($this->card($this->game, 'One'), $twoCards));
        $this->admin('POST', '/api/v1/admin/placements', $this->placementBody($this->card($this->game, 'Two'), $twoCards));
        $before = $this->snapshot();

        $tester = $this->runUpdate([array_replace($this->change(), $change)]);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString($error, preg_replace('/\s+/', ' ', $tester->getDisplay()) ?? '');
        self::assertSame($before, $this->snapshot());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function wrongCards(): iterable
    {
        yield 'unknown game' => [['game' => 'diablo-5'], 'game "diablo-5" is not in the catalog'];
        yield 'unknown group' => [['group' => 'season'], 'the game has no group "season"'];
        yield 'list group' => [['group' => 'upcoming'], 'group "upcoming" is shown as "list", not as "cards"'];
        yield 'group without a card' => [['group' => 'empty_cards'], 'must have exactly one card (a server with a placement), it has 0'];
        yield 'group with two cards' => [['group' => 'two_cards'], 'must have exactly one card (a server with a placement), it has 2'];
        yield 'impossible date' => [['opening_date' => '2027-02-30'], 'opening_date is required in the format Y-m-d'];
        yield 'no date' => [['opening_date' => null], 'opening_date is required in the format Y-m-d'];
        yield 'time with seconds' => [['opening_time' => '22:00:00'], 'opening_time is required in the format H:i'];
        yield 'one language' => [['description' => ['Сезон']], 'description must be a pair ["ru", "en"]'];
        yield 'empty english' => [['description' => ['Сезон', ' ']], 'description must be a pair ["ru", "en"]'];
        yield 'too long' => [['description' => ['Сезон', str_repeat('a', 10001)]], 'description in "en" is longer than 10000 characters'];
        yield 'name is not changed' => [['name' => 'Season 12'], 'unknown field "name"'];
        yield 'bad group code' => [['group' => 'diablo-4-season'], 'group must be the code of a group'];
    }

    public function testFileErrors(): void
    {
        $duplicate = $this->runUpdate([$this->change(), $this->change()]);
        self::assertSame(Command::FAILURE, $duplicate->getStatusCode());
        self::assertStringContainsString('Card 2 (diablo-4, diablo_4_season): the card is already changed by card 1.', $duplicate->getDisplay());

        $empty = $this->runUpdate([]);
        self::assertStringContainsString('non-empty "cards" list', $empty->getDisplay());

        $missing = $this->tester();
        $missing->execute(['file' => '/nonexistent/cards.json', '--format' => 'json']);
        self::assertSame(Command::FAILURE, $missing->getStatusCode());
        self::assertSame(['errors' => ['Cannot read the file "/nonexistent/cards.json".']], json_decode($missing->getDisplay(), true, 16, \JSON_THROW_ON_ERROR));

        $format = $this->runUpdate([$this->change()], ['--format' => 'xml']);
        self::assertSame(Command::INVALID, $format->getStatusCode());
    }

    /**
     * @return array<string, mixed>
     */
    private function change(): array
    {
        return ['game' => 'diablo-4', 'group' => 'diablo_4_season', 'opening_date' => '2027-03-02', 'opening_time' => '22:00', 'description' => ['🔥 Сезон 12', '🔥 Season 12']];
    }

    private function cardsGroup(int $game, string $code): int
    {
        $this->admin('POST', '/api/v1/admin/server-groups', ['game_id' => $game, 'code' => $code, 'title' => ['ru' => 'Сезон'], 'display_mode' => 'cards', 'servers_limit' => 1]);
        self::assertResponseStatusCodeSame(201);

        return $this->intAt($this->data(), 'id');
    }

    private function card(int $game, string $name): int
    {
        $this->admin('POST', '/api/v1/admin/servers', [
            'game_id' => $game, 'name' => $name, 'url' => 'https://diablo4.blizzard.com/',
            'description' => ['ru' => '🔥 Сезон 11', 'en' => '🔥 Season 11'], 'opening_date' => '2026-12-01', 'opening_time' => '20:30',
        ]);
        self::assertResponseStatusCodeSame(201);

        return $this->intAt($this->data(), 'id');
    }

    /**
     * @return array<mixed>
     */
    private function cardOnTheSite(): array
    {
        $groups = $this->data()['groups'] ?? null;
        self::assertIsArray($groups);
        $group = $groups[0] ?? null;
        self::assertIsArray($group);
        self::assertIsArray($group['servers'] ?? null);
        $entry = $group['servers'][0] ?? null;
        self::assertIsArray($entry);
        self::assertIsArray($entry['server'] ?? null);

        return $entry['server'];
    }

    private function snapshot(): string
    {
        return json_encode([
            $this->connection()->fetchAllAssociative('SELECT * FROM server_groups ORDER BY id'),
            $this->connection()->fetchAllAssociative('SELECT * FROM servers ORDER BY id'),
            $this->connection()->fetchAllAssociative('SELECT * FROM placements ORDER BY id'),
        ], \JSON_THROW_ON_ERROR);
    }

    /**
     * @param list<array<string, mixed>> $cards
     * @param array<string, bool|string> $options
     *
     * @return array{dry_run: bool, cards: list<array{game: string, group: string, server_id: int, result: string, before: array<string, mixed>, after: array<string, mixed>, warnings: list<string>}>}
     */
    private function jsonUpdate(array $cards, array $options = []): array
    {
        $tester = $this->runUpdate($cards, [...$options, '--format' => 'json']);
        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());

        /** @var array{dry_run: bool, cards: list<array{game: string, group: string, server_id: int, result: string, before: array<string, mixed>, after: array<string, mixed>, warnings: list<string>}>} $report */
        $report = json_decode($tester->getDisplay(), true, 16, \JSON_THROW_ON_ERROR);

        return $report;
    }

    /**
     * @param list<array<string, mixed>> $cards
     * @param array<string, bool|string> $options
     */
    private function runUpdate(array $cards, array $options = []): CommandTester
    {
        $file = sys_get_temp_dir().'/season-card-'.bin2hex(random_bytes(6)).'.json';
        file_put_contents($file, json_encode(['cards' => $cards], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE));
        $this->files[] = $file;

        $tester = $this->tester();
        $tester->execute(['file' => $file, ...$options]);

        return $tester;
    }

    private function tester(): CommandTester
    {
        return new CommandTester((new Application($this->client->getKernel()))->find('app:season-card:update'));
    }
}
