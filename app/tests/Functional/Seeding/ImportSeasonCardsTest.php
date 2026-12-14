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
 * card of Path of Exile 2. T-139: the league card of Path of Exile 2 is in the data file too, every card has a picture
 * (the logo of its server), and --update-image sets the picture of the cards that already exist.
 */
final class ImportSeasonCardsTest extends CatalogAdminTestCase
{
    /** game slug => [group code, name, url, opening date, opening time in Moscow time, picture file] */
    private const array CARDS = [
        'poe2' => ['poe2_new_league', 'Path of Exile 2', 'https://pathofexile2.com/ru/about', '2026-12-11', '21:00', 'poe2-league.png'],
        'diablo-4' => ['diablo_4_season', 'Diablo IV', 'https://diablo4.blizzard.com/', '2026-12-01', '20:30', 'diablo-4-season.png'],
        'last-epoch' => ['last_epoch_season', 'Last Epoch', 'https://lastepoch.com/', '2026-10-01', '19:00', 'last-epoch-season.png'],
    ];

    /** Temporary directory of the data files made by a test. */
    private ?string $directory = null;

    protected function tearDown(): void
    {
        if (null !== $this->directory) {
            (new Filesystem())->remove($this->directory);
        }

        parent::tearDown();
    }

    protected function setUp(): void
    {
        parent::setUp();

        (new Filesystem())->remove((string) static::getContainer()->getParameter('app.import_report_directory'));

        $this->request('PUT', '/api/v1/admin/settings', ['site_url' => 'https://example.com'], $this->administratorToken());
        self::assertResponseIsSuccessful();

        $now = new \DateTimeImmutable();
        foreach ([['lineage-2', 'Lineage 2', 1], ['poe2', 'Path of Exile 2', 2], ['diablo-4', 'Diablo IV', 8], ['last-epoch', 'Last Epoch', 12]] as [$slug, $name, $position]) {
            static::getContainer()->get(GameRepository::class)->save(new Game($slug, new LocalizedText(['ru' => $name, 'en' => $name]), $position, true, $now));
        }
    }

    public function testPreviewWritesNothing(): void
    {
        $output = $this->import([]);

        self::assertStringContainsString('Would be created: 3 card(s) (poe2, diablo-4, last-epoch)', $output);
        self::assertSame([0, 0, 0, 0], [$this->rows('server_groups'), $this->rows('servers'), $this->rows('placements'), $this->rows('media_files')]);
        self::assertDirectoryDoesNotExist((string) static::getContainer()->getParameter('app.import_report_directory'));
    }

    public function testExecuteCreatesTheCardsAsThePoe2One(): void
    {
        $output = $this->import(['--execute' => true]);

        self::assertStringContainsString('Created: 3 card(s) (poe2, diablo-4, last-epoch)', $output);
        self::assertSame(1, preg_match('/Report file: (\S+)/', $output, $match));
        self::assertFileExists($match[1]);

        $texts = $this->shippedDescriptions();
        foreach (self::CARDS as $slug => [$code, $name, $url, $date, $time, $picture]) {
            $game = $this->gameId($slug);
            self::assertSame(
                [['code' => $code, 'position' => 1, 'is_active' => true, 'servers_limit' => 1, 'sort_mode' => 'created_at', 'display_mode' => 'cards']],
                $this->connection()->fetchAllAssociative('SELECT code, position, is_active, servers_limit, sort_mode, display_mode FROM server_groups WHERE game_id = ?', [$game]),
                $slug,
            );
            self::assertSame(
                [['name' => $name, 'url' => $url, 'template_id' => null, 'is_active' => true, 'likes_count' => 0, 'online' => 0, 'max_online' => null,
                    'opening_date' => $date, 'opening_time' => $time.':00', 'attribute_values' => '[]', 'custom_attributes' => '[]']],
                $this->connection()->fetchAllAssociative('SELECT name, url, template_id, is_active, likes_count, online, max_online, opening_date, opening_time, attribute_values, custom_attributes FROM servers WHERE game_id = ?', [$game]),
                $slug,
            );
            self::assertSame($this->picture($picture), $this->cardLogo($slug), $slug);

            $placement = $this->connection()->fetchAssociative(
                'SELECT p.type, p.position, p.status, EXTRACT(DAY FROM p.expires_at - p.starts_at)::int AS days FROM placements p JOIN server_groups g ON g.id = p.group_id WHERE g.game_id = ?',
                [$game],
            );
            self::assertIsArray($placement);
            self::assertSame(['standard', null, 'active', 365], [$placement['type'], $placement['position'], $placement['status'], $placement['days']], $slug);

            $this->assertCardOnTheSite($slug, $code, $name, $url, $date, $time, $texts[$slug]);
        }

        self::assertSame(0, $this->rows('server_groups', "game_id = (SELECT id FROM games WHERE slug = 'lineage-2')"), 'Games outside the data file are not touched.');
        self::assertSame(3, $this->rows('media_files'));
    }

    public function testRepeatedRunAddsNothingAndKeepsAdminEdits(): void
    {
        $this->import(['--execute' => true]);
        $before = $this->snapshot();

        $output = $this->import(['--execute' => true]);
        self::assertStringContainsString('Created: 0 card(s)', $output);
        self::assertStringContainsString('Group exists, not touched: 3 (poe2, diablo-4, last-epoch)', $output);
        self::assertStringContainsString('Nothing was created', $output);
        self::assertSame($before, $this->snapshot());

        $output = $this->import(['--execute' => true, '--update-image' => true]);
        self::assertStringContainsString('Image updated: 0 card(s)', $output);
        self::assertStringContainsString('Nothing was created or updated', $output);
        self::assertSame($before, $this->snapshot(), 'The cards created with the picture need no update.');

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
        self::assertSame(3, $this->rows('servers'));
        self::assertSame(3, $this->rows('placements'));
    }

    /**
     * T-139: the league card of Path of Exile 2 was made in the admin panel, without a picture. Without the flag it is not
     * touched; --update-image gives it the picture of the data file and changes nothing else.
     */
    public function testUpdateImageSetsOnlyThePictureOfTheExistingCard(): void
    {
        $server = $this->manualPoe2Card();
        $before = $this->snapshot();
        $card = $this->poe2State();
        self::assertNull($card['server']['logo_id']);
        self::assertNull($this->shownPoe2Card()['logo_url'], 'The catalog of the game is cached without a picture.');

        $output = $this->import(['--execute' => true, '--file' => $this->dataFile(['poe2'])]);
        self::assertStringContainsString('Group exists, not touched: 1 (poe2)', $output);
        self::assertStringNotContainsString('Image', $output);
        self::assertSame($before, $this->snapshot(), 'Without --update-image the existing card is not touched.');

        $output = $this->import(['--update-image' => true]);
        self::assertStringContainsString('Would be created: 2 card(s) (diablo-4, last-epoch)', $output);
        self::assertStringContainsString('Image would be updated: 1 card(s) (poe2)', $output);
        self::assertSame($before, $this->snapshot(), 'The preview writes nothing.');
        self::assertSame(0, $this->rows('media_files'));

        $output = $this->import(['--execute' => true, '--update-image' => true]);
        self::assertStringContainsString('Created: 2 card(s) (diablo-4, last-epoch)', $output);
        self::assertStringContainsString('Image updated: 1 card(s) (poe2)', $output);
        self::assertSame(1, preg_match('/Report file: (\S+)/', $output, $match));
        $report = json_decode((string) file_get_contents($match[1]), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($report);
        self::assertSame([['diablo-4', 'last-epoch'], ['poe2']], [$report['created'], $report['image_updated']]);

        self::assertSame($this->picture('poe2-league.png'), $this->cardLogo('poe2'));
        self::assertSame(1, $this->rows('servers', "game_id = (SELECT id FROM games WHERE slug = 'poe2')"), 'No second card.');
        $after = $this->poe2State();
        self::assertSame($this->withoutLogo($card), $this->withoutLogo($after), 'Name, date, text, group and placement stay as they are.');

        $shown = $this->shownPoe2Card();
        self::assertSame([$server, 'Своё название'], [$shown['id'], $shown['name']]);
        self::assertIsString($shown['logo_url']);
        self::assertStringEndsWith('.png', $shown['logo_url'], 'The site gets the new picture: the cache of the game is reset.');

        $output = $this->import(['--execute' => true, '--update-image' => true]);
        self::assertStringContainsString('Image updated: 0 card(s)', $output);
        self::assertStringContainsString('Nothing was created or updated', $output);
        self::assertSame($after, $this->poe2State(), 'A repeated run changes nothing.');
        self::assertSame(3, $this->rows('media_files'));
    }

    /**
     * T-139: a group without a single card with an active placement gets no picture; the run does not fail.
     */
    public function testUpdateImageSkipsAGroupWithoutTheCard(): void
    {
        $this->manualPoe2Card();
        $this->connection()->executeStatement("UPDATE placements SET status = 'disabled'");
        $before = $this->snapshot();

        $output = $this->import(['--execute' => true, '--update-image' => true, '--file' => $this->dataFile(['poe2'])]);

        self::assertStringContainsString('Image updated: 0 card(s)', $output);
        self::assertStringContainsString('the image is not set: poe2', preg_replace('/\s+/', ' ', $output) ?? '');
        self::assertSame($before, $this->snapshot());
        self::assertSame(0, $this->rows('media_files'));
    }

    /**
     * T-139: a card without "logo" in the data file is created without a picture and is not touched by --update-image.
     */
    public function testCardWithoutPictureInTheDataFile(): void
    {
        $file = $this->dataFile(['diablo-4'], withLogo: false);

        $this->import(['--execute' => true, '--file' => $file]);
        self::assertNull($this->cardLogo('diablo-4'));

        $output = $this->import(['--execute' => true, '--update-image' => true, '--file' => $file]);
        self::assertStringContainsString('Group exists, not touched: 1 (diablo-4)', $output);
        self::assertNull($this->cardLogo('diablo-4'));
        self::assertSame(0, $this->rows('media_files'));
    }

    /**
     * The shipped pictures (T-139, decision of the Lead): square PNG 256x256 of at most 40 KB.
     */
    public function testShippedPicturesFitTheSite(): void
    {
        $directory = static::getContainer()->getParameter('kernel.project_dir').'/data/games';
        $files = [...glob($directory.'/logos/*.png') ?: [], ...glob($directory.'/season-cards/*.png') ?: []];
        self::assertCount(8, $files);

        foreach ($files as $file) {
            $image = getimagesize($file);
            self::assertIsArray($image, $file);
            self::assertSame([256, 256, 'image/png'], [$image[0], $image[1], $image['mime']], $file);
            self::assertLessThanOrEqual(40 * 1024, filesize($file), $file);
        }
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
        yield 'picture outside the directory' => [['logo' => '../logos/cs2.png'], 'without directories'];
        yield 'missing picture' => [['logo' => 'nope.png'], 'does not exist'];
        yield 'picture name of another type' => [['logo' => 42], 'must be a file name'];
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
            self::assertSame([$name, $url, $text, $date, $time, []], [$server['name'], $server['url'], $server['description'], $server['opening_date'], $server['opening_time'], $server['attributes']], $slug.' '.$language);
            self::assertIsString($server['logo_url'], $slug);
            self::assertStringEndsWith('.png', $server['logo_url'], $slug);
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

    /**
     * The league card of Path of Exile 2 as it is on dev: made in the admin panel, without a picture.
     */
    private function manualPoe2Card(): int
    {
        $poe = $this->gameId('poe2');
        $this->admin('POST', '/api/v1/admin/server-groups', ['game_id' => $poe, 'code' => 'poe2_new_league', 'title' => ['ru' => 'Path of Exile 2', 'en' => 'Path of Exile 2'], 'display_mode' => 'cards', 'servers_limit' => 1, 'position' => 3]);
        self::assertResponseStatusCodeSame(201);
        $group = $this->intAt($this->data(), 'id');

        $this->admin('POST', '/api/v1/admin/servers', ['game_id' => $poe, 'name' => 'Своё название', 'url' => 'https://pathofexile2.com/ru/about', 'description' => ['ru' => 'Свой текст', 'en' => 'Own text'],
            'opening_date' => '2026-12-11', 'opening_time' => '21:00']);
        self::assertResponseStatusCodeSame(201, (string) $this->client->getResponse()->getContent());
        $server = $this->intAt($this->data(), 'id');

        $this->admin('POST', '/api/v1/admin/placements', $this->placementBody($server, $group));
        self::assertResponseStatusCodeSame(201);

        return $server;
    }

    /**
     * A copy of the shipped data file with the cards of the given games, next to the shipped pictures.
     *
     * @param list<string> $slugs
     */
    private function dataFile(array $slugs, bool $withLogo = true): string
    {
        $shipped = static::getContainer()->getParameter('kernel.project_dir').'/data/games';
        /** @var array{cards: list<array<string, mixed>>} $data */
        $data = json_decode((string) file_get_contents($shipped.'/season-cards.json'), true, 512, \JSON_THROW_ON_ERROR);
        $cards = array_values(array_filter($data['cards'], static fn (array $card): bool => \in_array($card['game'], $slugs, true)));
        if (!$withLogo) {
            $cards = array_map(static fn (array $card): array => array_diff_key($card, ['logo' => true]), $cards);
        }

        $this->directory ??= sys_get_temp_dir().'/season-cards-'.bin2hex(random_bytes(4));
        (new Filesystem())->mirror($shipped.'/season-cards', $this->directory.'/season-cards');
        $file = $this->directory.'/'.implode('-', $slugs).'.json';
        file_put_contents($file, json_encode(['cards' => $cards], \JSON_THROW_ON_ERROR));

        return $file;
    }

    /**
     * @return array{int, int, int, string}|null size, width, height and type of the logo of the card of the game
     */
    private function cardLogo(string $slug): ?array
    {
        $logo = $this->connection()->fetchAssociative(
            'SELECT m.size, m.width, m.height, m.mime_type FROM servers s JOIN games g ON g.id = s.game_id JOIN media_files m ON m.id = s.logo_id WHERE g.slug = ?',
            [$slug],
        );
        if (false === $logo) {
            return null;
        }
        self::assertIsInt($logo['size']);
        self::assertIsInt($logo['width']);
        self::assertIsInt($logo['height']);
        self::assertIsString($logo['mime_type']);

        return [$logo['size'], $logo['width'], $logo['height'], $logo['mime_type']];
    }

    /**
     * The server of the league card on the page of Path of Exile 2.
     *
     * @return array<mixed>
     */
    private function shownPoe2Card(): array
    {
        $this->request('GET', '/api/v1/games/poe2/catalog');
        self::assertResponseIsSuccessful();
        $content = (string) $this->client->getResponse()->getContent();
        $groups = $this->data()['groups'] ?? null;
        self::assertIsArray($groups, $content);
        self::assertIsArray($groups[0] ?? null, $content);
        self::assertIsArray($groups[0]['servers'] ?? null, $content);
        self::assertIsArray($groups[0]['servers'][0] ?? null, $content);
        $server = $groups[0]['servers'][0]['server'] ?? null;
        self::assertIsArray($server, $content);

        return $server;
    }

    /**
     * @return array{int, int, int, string}
     */
    private function picture(string $name): array
    {
        $file = static::getContainer()->getParameter('kernel.project_dir').'/data/games/season-cards/'.$name;
        $image = getimagesize($file);
        self::assertIsArray($image);

        return [(int) filesize($file), $image[0], $image[1], $image['mime']];
    }

    /**
     * @return array{server: array<string, mixed>, group: array<string, mixed>, placement: array<string, mixed>}
     */
    private function poe2State(): array
    {
        $server = $this->connection()->fetchAssociative("SELECT s.* FROM servers s JOIN games g ON g.id = s.game_id WHERE g.slug = 'poe2'");
        $group = $this->connection()->fetchAssociative("SELECT sg.* FROM server_groups sg JOIN games g ON g.id = sg.game_id WHERE g.slug = 'poe2'");
        self::assertIsArray($server);
        self::assertIsArray($group);
        $placement = $this->connection()->fetchAssociative('SELECT * FROM placements WHERE group_id = ?', [$group['id']]);
        self::assertIsArray($placement);

        return ['server' => $server, 'group' => $group, 'placement' => $placement];
    }

    /**
     * @param array{server: array<string, mixed>, group: array<string, mixed>, placement: array<string, mixed>} $state
     *
     * @return array{server: array<string, mixed>, group: array<string, mixed>, placement: array<string, mixed>}
     */
    private function withoutLogo(array $state): array
    {
        $state['server'] = array_diff_key($state['server'], ['logo_id' => true, 'updated_at' => true]);

        return $state;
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
