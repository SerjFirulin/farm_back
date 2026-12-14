<?php

declare(strict_types=1);

namespace App\Tests\Functional\Seeding;

use App\Catalog\Domain\GameRepository;
use App\Catalog\Domain\Model\Game;
use App\Shared\Domain\LocalizedText;
use App\Tests\Functional\Catalog\CatalogAdminTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;

/**
 * T-135: the cards of the current season of Diablo IV and Last Epoch from the shipped data file, set up as the league
 * card of Path of Exile 2.
 */
final class ImportSeasonCardsTest extends CatalogAdminTestCase
{
    /** game slug => [group code, name, url, opening date, opening time in Moscow time] */
    private const array CARDS = [
        'diablo-4' => ['diablo_4_season', 'Diablo IV', 'https://diablo4.blizzard.com/', '2026-12-01', '20:30'],
        'last-epoch' => ['last_epoch_season', 'Last Epoch', 'https://lastepoch.com/', '2026-10-01', '19:00'],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        (new Filesystem())->remove((string) static::getContainer()->getParameter('app.import_report_directory'));

        $this->request('PUT', '/api/v1/admin/settings', ['site_url' => 'https://example.com'], $this->administratorToken());
        self::assertResponseIsSuccessful();

        $now = new \DateTimeImmutable();
        foreach ([['poe2', 'Path of Exile 2', 2], ['diablo-4', 'Diablo IV', 8], ['last-epoch', 'Last Epoch', 12]] as [$slug, $name, $position]) {
            static::getContainer()->get(GameRepository::class)->save(new Game($slug, new LocalizedText(['ru' => $name, 'en' => $name]), $position, true, $now));
        }
    }

    public function testPreviewWritesNothing(): void
    {
        $output = $this->import([]);

        self::assertStringContainsString('Would be created: 2 card(s) (diablo-4, last-epoch)', $output);
        self::assertSame([0, 0, 0], [$this->rows('server_groups'), $this->rows('servers'), $this->rows('placements')]);
        self::assertDirectoryDoesNotExist((string) static::getContainer()->getParameter('app.import_report_directory'));
    }

    public function testExecuteCreatesTheCardsAsThePoe2One(): void
    {
        $output = $this->import(['--execute' => true]);

        self::assertStringContainsString('Created: 2 card(s) (diablo-4, last-epoch)', $output);
        self::assertSame(1, preg_match('/Report file: (\S+)/', $output, $match));
        self::assertFileExists($match[1]);

        $texts = $this->shippedDescriptions();
        foreach (self::CARDS as $slug => [$code, $name, $url, $date, $time]) {
            $game = $this->gameId($slug);
            self::assertSame(
                [['code' => $code, 'position' => 1, 'is_active' => true, 'servers_limit' => 1, 'sort_mode' => 'created_at', 'display_mode' => 'cards']],
                $this->connection()->fetchAllAssociative('SELECT code, position, is_active, servers_limit, sort_mode, display_mode FROM server_groups WHERE game_id = ?', [$game]),
                $slug,
            );
            self::assertSame(
                [['name' => $name, 'url' => $url, 'template_id' => null, 'logo_id' => null, 'is_active' => true, 'likes_count' => 0, 'online' => 0, 'max_online' => null,
                    'opening_date' => $date, 'opening_time' => $time.':00', 'attribute_values' => '[]', 'custom_attributes' => '[]']],
                $this->connection()->fetchAllAssociative('SELECT name, url, template_id, logo_id, is_active, likes_count, online, max_online, opening_date, opening_time, attribute_values, custom_attributes FROM servers WHERE game_id = ?', [$game]),
                $slug,
            );

            $placement = $this->connection()->fetchAssociative(
                'SELECT p.type, p.position, p.status, EXTRACT(DAY FROM p.expires_at - p.starts_at)::int AS days FROM placements p JOIN server_groups g ON g.id = p.group_id WHERE g.game_id = ?',
                [$game],
            );
            self::assertIsArray($placement);
            self::assertSame(['standard', null, 'active', 365], [$placement['type'], $placement['position'], $placement['status'], $placement['days']], $slug);

            $this->assertCardOnTheSite($slug, $code, $name, $url, $date, $time, $texts[$slug]);
        }

        self::assertSame(0, $this->rows('server_groups', "game_id = (SELECT id FROM games WHERE slug = 'poe2')"), 'Games outside the data file are not touched.');
    }

    public function testRepeatedRunAddsNothingAndKeepsAdminEdits(): void
    {
        $this->import(['--execute' => true]);
        $before = $this->snapshot();

        $output = $this->import(['--execute' => true]);
        self::assertStringContainsString('Created: 0 card(s)', $output);
        self::assertStringContainsString('Group exists, not touched: 2 (diablo-4, last-epoch)', $output);
        self::assertStringContainsString('Nothing was created', $output);
        self::assertSame($before, $this->snapshot());

        // The business edits the card in the admin panel when a new season starts, as the card of Path of Exile 2.
        $server = $this->connection()->fetchOne("SELECT s.id FROM servers s JOIN games g ON g.id = s.game_id WHERE g.slug = 'diablo-4'");
        self::assertIsInt($server);
        $this->admin('GET', '/api/v1/admin/servers/'.$server);
        self::assertResponseIsSuccessful();
        self::assertSame('2026-12-01', $this->data()['opening_date']);
        $this->admin('PUT', '/api/v1/admin/servers/'.$server, [
            'name' => 'Diablo IV', 'url' => 'https://diablo4.blizzard.com/', 'description' => ['ru' => 'Сезон 17', 'en' => 'Season 17'],
            'opening_date' => '2027-03-01', 'opening_time' => '20:00',
        ]);
        self::assertResponseIsSuccessful();
        $group = $this->connection()->fetchOne("SELECT id FROM server_groups WHERE code = 'last_epoch_season'");
        self::assertIsInt($group);
        $this->admin('PUT', '/api/v1/admin/server-groups/'.$group, ['code' => 'last_epoch_season', 'title' => ['ru' => 'Last Epoch'], 'display_mode' => 'cards', 'servers_limit' => 1, 'is_active' => false]);
        self::assertResponseIsSuccessful();
        $edited = $this->snapshot();

        $this->import(['--execute' => true]);
        self::assertSame($edited, $this->snapshot());
        self::assertSame(2, $this->rows('servers'));
        self::assertSame(2, $this->rows('placements'));
    }

    public function testMissingGameFailsAndWritesNothing(): void
    {
        $this->connection()->executeStatement("DELETE FROM games WHERE slug = 'last-epoch'");

        $tester = $this->tester();
        $tester->execute(['--execute' => true]);

        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString('Game "last-epoch" does not exist in the catalog', $tester->getDisplay());
        self::assertSame([0, 0, 0], [$this->rows('server_groups'), $this->rows('servers'), $this->rows('placements')]);
    }

    /**
     * @param array<string, mixed> $card
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('wrongCards')]
    public function testWrongDataFileFails(array $card, string $error): void
    {
        $file = tempnam(sys_get_temp_dir(), 'season-cards');
        self::assertIsString($file);
        $valid = ['game' => 'diablo-4', 'group' => ['code' => 'diablo_4_season', 'title' => ['Diablo IV', 'Diablo IV']], 'name' => 'Diablo IV', 'url' => 'https://diablo4.blizzard.com/',
            'description' => ['Сезон', 'Season'], 'opening_date' => '2026-12-01', 'opening_time' => '20:30'];
        file_put_contents($file, json_encode(['cards' => [array_replace($valid, $card)]], \JSON_THROW_ON_ERROR));

        try {
            $tester = $this->tester();
            $tester->execute(['--execute' => true, '--file' => $file]);
        } finally {
            unlink($file);
        }

        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString($error, preg_replace('/\s+/', ' ', $tester->getDisplay()) ?? '');
        self::assertSame(0, $this->rows('server_groups'));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function wrongCards(): iterable
    {
        yield 'hyphen in the group code' => [['group' => ['code' => 'diablo-4_season', 'title' => ['D', 'D']]], 'group code'];
        yield 'one language' => [['description' => ['Сезон']], 'pair'];
        yield 'time with seconds' => [['opening_time' => '20:30:00'], 'format H:i'];
        yield 'impossible date' => [['opening_date' => '2026-02-30'], 'format Y-m-d'];
        yield 'relative url' => [['url' => '/season'], 'absolute http(s)'];
    }

    private function assertCardOnTheSite(string $slug, string $code, string $name, string $url, string $date, string $time, LocalizedText $description): void
    {
        foreach ($description->toArray() as $language => $text) {
            $this->request('GET', '/api/v1/games/'.$slug.'/catalog', headers: ['Accept-Language' => $language]);
            self::assertResponseIsSuccessful();
            $catalog = $this->data();
            self::assertSame(1, $catalog['servers_total'], $slug);
            $groups = $catalog['groups'];
            self::assertIsArray($groups);
            self::assertCount(1, $groups);
            self::assertIsArray($groups[0]);
            self::assertSame([$code, 'cards', $name], [$groups[0]['code'], $groups[0]['display_mode'], $groups[0]['title']], $slug);
            self::assertIsArray($groups[0]['servers']);
            self::assertCount(1, $groups[0]['servers']);
            self::assertIsArray($groups[0]['servers'][0]);
            $server = $groups[0]['servers'][0]['server'];
            self::assertIsArray($server);
            self::assertSame([$name, $url, $text, $date, $time, null, []], [$server['name'], $server['url'], $server['description'], $server['opening_date'], $server['opening_time'], $server['logo_url'], $server['attributes']], $slug.' '.$language);
        }

        $this->request('GET', '/api/v1/seo?page=game&slug='.$slug);
        self::assertResponseIsSuccessful();
        self::assertSame('index,follow', $this->data()['robots'], $slug);

        $this->request('GET', '/api/v1/seo/sitemap.xml');
        self::assertResponseIsSuccessful();
        $sitemap = (string) $this->client->getResponse()->getContent();
        foreach (['ru', 'en'] as $language) {
            self::assertStringContainsString('<loc>https://example.com/'.$language.'/games/'.$slug.'</loc>', $sitemap);
        }
    }

    /**
     * @return array<string, LocalizedText>
     */
    private function shippedDescriptions(): array
    {
        $file = static::getContainer()->getParameter('kernel.project_dir').'/data/games/season-cards.json';
        /** @var array{cards: list<array{game: string, description: array{0: string, 1: string}}>} $data */
        $data = json_decode((string) file_get_contents($file), true, 512, \JSON_THROW_ON_ERROR);

        $texts = [];
        foreach ($data['cards'] as $card) {
            $texts[$card['game']] = new LocalizedText(['ru' => $card['description'][0], 'en' => $card['description'][1]]);
        }
        self::assertSame(array_keys(self::CARDS), array_keys($texts));

        return $texts;
    }

    /**
     * @param array<string, mixed> $options
     */
    private function import(array $options): string
    {
        $tester = $this->tester();
        $tester->execute($options);
        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());

        return $tester->getDisplay();
    }

    private function tester(): CommandTester
    {
        return new CommandTester((new Application($this->client->getKernel()))->find('app:import:season-cards'));
    }

    private function gameId(string $slug): int
    {
        $id = $this->connection()->fetchOne('SELECT id FROM games WHERE slug = ?', [$slug]);
        self::assertIsInt($id);

        return $id;
    }

    private function snapshot(): string
    {
        return json_encode([
            $this->connection()->fetchAllAssociative('SELECT * FROM server_groups ORDER BY id'),
            $this->connection()->fetchAllAssociative('SELECT * FROM servers ORDER BY id'),
            $this->connection()->fetchAllAssociative('SELECT * FROM placements ORDER BY id'),
        ], \JSON_THROW_ON_ERROR);
    }

    private function rows(string $table, string $where = 'true'): int
    {
        $value = $this->connection()->fetchOne(\sprintf('SELECT COUNT(*) FROM %s WHERE %s', $table, $where));
        self::assertIsScalar($value);

        return (int) $value;
    }
}
