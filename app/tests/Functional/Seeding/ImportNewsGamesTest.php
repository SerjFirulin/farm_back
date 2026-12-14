<?php

declare(strict_types=1);

namespace App\Tests\Functional\Seeding;

use App\Catalog\Domain\GameRepository;
use App\Catalog\Domain\Model\Game;
use App\Catalog\Domain\Model\ServerGroup;
use App\Catalog\Domain\Model\ServerGroupDisplayMode;
use App\Catalog\Domain\Model\ServerGroupSortMode;
use App\Catalog\Domain\ServerGroupRepository;
use App\Shared\Domain\LocalizedText;
use App\Tests\Functional\Catalog\CatalogAdminTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;

/**
 * T-118: "app:import:games" creates games without a template (news games) with SEO, H1 and a description,
 * and with --update refreshes the logo, SEO texts and description of existing games.
 */
final class ImportNewsGamesTest extends CatalogAdminTestCase
{
    private const string DATA = __DIR__.'/../../../data/games';

    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();

        (new Filesystem())->remove((string) static::getContainer()->getParameter('app.import_report_directory'));
        $this->directory = sys_get_temp_dir().'/games-import-'.bin2hex(random_bytes(4));
        mkdir($this->directory.'/logos', 0o775, true);
        foreach (['minecraft', 'rust'] as $slug) {
            copy(self::DATA.'/logos/'.$slug.'.png', $this->directory.'/logos/'.$slug.'.png');
        }
        copy(self::DATA.'/logos/minecraft.png', $this->directory.'/logos/diablo-4.png');
        copy(self::DATA.'/logos/rust.png', $this->directory.'/logos/lineage-2.png');

        $now = new \DateTimeImmutable();
        $container = static::getContainer();
        foreach ([['lineage-2', 1], ['poe2', 2]] as [$slug, $position]) {
            $game = new Game($slug, new LocalizedText(['ru' => $slug]), $position, true, $now);
            $container->get(GameRepository::class)->save($game);
            $container->get(ServerGroupRepository::class)->save(new ServerGroup($game, 'popular', new LocalizedText(['ru' => 'Топ']), 1, true, null, ServerGroupSortMode::CreatedAt, ServerGroupDisplayMode::List, $now));
        }
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->directory);

        parent::tearDown();
    }

    public function testCreatesNewsGameWithoutTemplateAndGroups(): void
    {
        $this->write([$this->newsGame()]);

        $preview = $this->import([]);
        self::assertStringContainsString('game, logo, seo, description', $preview);
        self::assertSame(2, $this->rows('games'));

        $this->import(['--execute' => true]);

        $gameId = $this->gameId('diablo-4');
        self::assertSame(1, $this->rows('games', "slug = 'diablo-4' AND is_active = true AND logo_id IS NOT NULL AND position = 8"));
        self::assertSame(0, $this->rows('attribute_templates', 'game_id = '.$gameId));
        self::assertSame(0, $this->rows('server_groups', 'game_id = '.$gameId));
        self::assertSame(1, $this->rows('cms_content_blocks', "code = 'seo_game_diablo_4' AND is_active = true AND position = 0 AND image_id IS NULL"));

        $this->request('GET', '/api/v1/seo?page=game&slug=diablo-4', headers: ['Accept-Language' => 'en']);
        self::assertSame('Diablo IV: Game News and Updates', $this->data()['meta_title']);
        self::assertSame('Diablo IV News', $this->data()['h1']);

        $this->request('GET', '/api/v1/content-blocks', headers: ['Accept-Language' => 'en']);
        $block = array_values(array_filter($this->data(), static fn (mixed $block): bool => \is_array($block) && 'seo_game_diablo_4' === $block['code']))[0] ?? null;
        self::assertIsArray($block);
        self::assertSame('About the game', $block['title']);
        self::assertSame($this->text('en'), $block['content']);

        $this->request('GET', '/api/v1/games/diablo-4/catalog');
        self::assertSame(0, $this->data()['servers_total']);
        self::assertSame([], $this->data()['groups']);

        $repeat = $this->import(['--execute' => true, '--update' => true]);
        self::assertStringContainsString('Created: 0 game(s)', $repeat);
        self::assertStringContainsString('Updated: 0 game(s)', $repeat);
        self::assertStringContainsString('Complete already: 1', $repeat);
        self::assertSame(1, $this->rows('media_files'));
    }

    public function testNewGameWithoutTemplateNeedsDescriptionAndH1(): void
    {
        $game = $this->newsGame();
        unset($game['description']);
        $this->write([$game]);
        self::assertStringContainsString('"seo.h1" and "description" are required', $this->failingImport());

        $game = $this->newsGame();
        unset($game['seo']['h1']);
        $this->write([$game]);
        self::assertStringContainsString('"seo.h1" and "description" are required', $this->failingImport());

        $game = $this->newsGame();
        unset($game['seo']);
        $this->write([$game]);
        self::assertStringContainsString('"seo" is required', $this->failingImport());

        self::assertSame(2, $this->rows('games'));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function wrongGames(): iterable
    {
        yield 'short description' => [['description' => ['title' => null, 'content' => ['Коротко.', 'Short.']]], 'must be 400-1000 characters'];
        yield 'long description' => [['description' => ['content' => [str_repeat('а', 1001), str_repeat('a', 1001)]]], 'longer than 1000'];
        yield 'HTML description' => [['description' => ['content' => ['<p>'.str_repeat('а', 500).'</p>', str_repeat('a', 500)]]], 'without HTML'];
        yield 'one language' => [['seo' => ['title' => ['Заголовок'], 'description' => ['a', 'b']]], 'must be a pair'];
        yield 'logo outside the directory' => [['logo' => '../logos/diablo-4.png'], 'without directories'];
        yield 'logo path' => [['logo' => '/etc/passwd'], 'without directories'];
        yield 'missing logo' => [['logo' => 'nope.png'], 'does not exist'];
        yield 'extension of another type' => [['logo' => 'fake.jpg'], 'does not match the image type'];
        yield 'not an image' => [['logo' => 'text.png'], 'is not a PNG, JPEG or WebP image'];
        yield 'too small' => [['logo' => 'tiny.png'], 'must be a square of 128-1024 px'];
    }

    /**
     * @param array<string, mixed> $override
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('wrongGames')]
    public function testWrongGameDataWritesNothing(array $override, string $error): void
    {
        copy(self::DATA.'/logos/minecraft.png', $this->directory.'/logos/fake.jpg');
        file_put_contents($this->directory.'/logos/text.png', 'not an image');
        file_put_contents($this->directory.'/logos/tiny.png', (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==', true));
        $this->write([array_replace($this->newsGame(), $override)]);

        self::assertStringContainsString($error, $this->failingImport());
        self::assertSame(2, $this->rows('games'));
        self::assertSame(0, $this->rows('media_files'));
    }

    public function testProtectedGameCannotGetATemplate(): void
    {
        $game = ['slug' => 'poe2', 'name' => ['Path of Exile 2', 'Path of Exile 2'], 'position' => 2, 'logo' => 'diablo-4.png', 'template' => ['name' => 'x', 'fields' => []]];
        $this->write([$game]);

        self::assertStringContainsString('its template must not be changed', $this->failingImport());
    }

    public function testUpdateRefreshesLogoSeoAndDescriptionOnly(): void
    {
        $this->write([$this->newsGame(), $this->catalogGame()]);
        $this->import(['--execute' => true]);
        $rustId = $this->gameId('rust');
        $this->admin('PUT', '/api/v1/admin/seo', ['page' => 'game', 'game_id' => $rustId, 'meta_title' => ['ru' => 'Старый', 'en' => 'Old'], 'og_title' => ['ru' => 'OG'], 'robots' => 'noindex,follow']);
        self::assertResponseIsSuccessful();
        $server = $this->createServer($rustId);
        $before = $this->snapshot($rustId);

        $diablo = $this->newsGame();
        $diablo['seo']['h1'] = ['Diablo IV: всё о сезонах', 'Diablo IV Seasons'];
        $diablo['description']['content'] = [$this->text('ru').' Ещё.', $this->text('en').' More.'];
        $diablo['logo'] = 'rust.png';
        $rust = $this->catalogGame();
        $rust['seo']['title'] = ['Rust: новости', 'Rust News'];
        $this->write([$diablo, $rust]);

        $withoutUpdate = $this->import(['--execute' => true]);
        self::assertStringContainsString('Complete already: 2', $withoutUpdate, 'Existing parts are not changed without --update.');

        $preview = $this->import(['--update' => true]);
        self::assertStringContainsString('Would be updated: 2 game(s)', $preview);
        self::assertStringContainsString('logo, seo, description', $preview);

        $this->import(['--execute' => true, '--update' => true]);

        $this->request('GET', '/api/v1/seo?page=game&slug=diablo-4', headers: ['Accept-Language' => 'ru']);
        self::assertSame('Diablo IV: всё о сезонах', $this->data()['h1']);
        $this->request('GET', '/api/v1/seo?page=game&slug=rust', headers: ['Accept-Language' => 'en']);
        self::assertSame('Rust News', $this->data()['meta_title']);
        self::assertSame('noindex,follow', $this->connection()->fetchOne('SELECT robots FROM seo_entries WHERE page_key = ?', ['game:'.$rustId]), 'Other SEO fields stay.');
        $ogTitle = $this->connection()->fetchOne('SELECT og_title FROM seo_entries WHERE page_key = ?', ['game:'.$rustId]);
        self::assertIsString($ogTitle);
        self::assertStringContainsString('"OG"', $ogTitle);
        self::assertStringEndsWith(' Ещё.', $this->blockContent('seo_game_diablo_4', 'ru'));
        self::assertSame(3, $this->rows('media_files'), 'The old logo stays in the media library.');
        self::assertSame(915, $this->connection()->fetchOne('SELECT m.size FROM games g JOIN media_files m ON m.id = g.logo_id WHERE g.slug = ?', ['diablo-4']));
        self::assertSame($before, $this->snapshot($rustId), 'Game, templates, groups and servers are not touched.');
        self::assertSame(1, $this->rows('servers', 'id = '.$server));

        $repeat = $this->import(['--execute' => true, '--update' => true]);
        self::assertStringContainsString('Updated: 0 game(s)', $repeat);
        self::assertStringContainsString('Nothing was created or updated', $repeat);
    }

    public function testLineageGetsOnlyALogo(): void
    {
        $lineageId = $this->gameId('lineage-2');
        $this->admin('PUT', '/api/v1/admin/seo', ['page' => 'game', 'game_id' => $lineageId, 'meta_title' => ['ru' => 'Серверы Lineage 2']]);
        $before = $this->connection()->fetchAllAssociative('SELECT * FROM seo_entries ORDER BY id');
        $groups = $this->connection()->fetchAllAssociative('SELECT * FROM server_groups ORDER BY id');
        $this->write([['slug' => 'lineage-2', 'name' => ['Lineage 2', 'Lineage 2'], 'position' => 1, 'logo' => 'lineage-2.png']]);

        $this->import(['--execute' => true, '--update' => true]);

        self::assertSame(1, $this->rows('games', "slug = 'lineage-2' AND logo_id IS NOT NULL"));
        self::assertSame($before, $this->connection()->fetchAllAssociative('SELECT * FROM seo_entries ORDER BY id'));
        self::assertSame($groups, $this->connection()->fetchAllAssociative('SELECT * FROM server_groups ORDER BY id'));
        self::assertSame(0, $this->rows('cms_content_blocks'));
        self::assertSame(0, $this->rows('attribute_templates'));

        $this->request('GET', '/api/v1/games');
        $lineage = $this->first();
        self::assertSame('lineage-2', $lineage['slug']);
        self::assertIsString($lineage['logo_url']);
    }

    /**
     * @return array{slug: string, name: list<string>, position: int, logo: string, seo: array<string, list<string>>, description: array{title: list<string>|null, content: list<string>}}
     */
    private function newsGame(): array
    {
        return [
            'slug' => 'diablo-4',
            'name' => ['Diablo IV', 'Diablo IV'],
            'position' => 8,
            'logo' => 'diablo-4.png',
            'seo' => [
                'title' => ['Diablo IV: новости и обновления игры', 'Diablo IV: Game News and Updates'],
                'description' => ['Сезоны и обновления Diablo IV.', 'Seasons and updates of Diablo IV.'],
                'h1' => ['Diablo IV: новости игры', 'Diablo IV News'],
                'keywords' => ['diablo 4', 'diablo 4'],
            ],
            'description' => [
                'title' => ['Об игре', 'About the game'],
                'content' => [$this->text('ru'), $this->text('en')],
            ],
        ];
    }

    /**
     * A game with a template, as created by T-066.
     *
     * @return array{slug: string, name: list<string>, position: int, logo: string, seo: array<string, list<string>>, template: array<string, mixed>}
     */
    private function catalogGame(): array
    {
        return [
            'slug' => 'rust',
            'name' => ['Rust', 'Rust'],
            'position' => 5,
            'logo' => 'rust.png',
            'seo' => ['title' => ['Серверы Rust', 'Rust Servers'], 'description' => ['Каталог', 'Catalog']],
            'template' => ['name' => 'Rust: сервер', 'fields' => [['key' => 'ip', 'type' => 'text', 'label' => ['Адрес', 'Address'], 'required' => true]]],
        ];
    }

    private function text(string $language): string
    {
        return rtrim('ru' === $language
            ? "Первый абзац об игре.\n\n".str_repeat('Сезоны и обновления выходят регулярно. ', 12)
            : "First paragraph about the game.\n\n".str_repeat('Seasons and updates come out regularly. ', 12));
    }

    /**
     * @param list<array<string, mixed>> $games
     */
    private function write(array $games): void
    {
        /** @var array{groups: list<mixed>} $data */
        $data = json_decode((string) file_get_contents(self::DATA.'/games.json'), true, 512, \JSON_THROW_ON_ERROR);
        file_put_contents($this->directory.'/games.json', json_encode(['groups' => $data['groups'], 'games' => $games], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE));
    }

    /**
     * @param array<string, mixed> $options
     */
    private function import(array $options): string
    {
        $tester = new CommandTester((new Application($this->client->getKernel()))->find('app:import:games'));
        $tester->execute(['--file' => $this->directory.'/games.json'] + $options);
        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());

        return $tester->getDisplay();
    }

    private function failingImport(): string
    {
        $tester = new CommandTester((new Application($this->client->getKernel()))->find('app:import:games'));
        $tester->execute(['--file' => $this->directory.'/games.json', '--execute' => true]);
        self::assertSame(1, $tester->getStatusCode(), $tester->getDisplay());

        return preg_replace('/\s+/', ' ', $tester->getDisplay()) ?? '';
    }

    private function gameId(string $slug): int
    {
        $id = $this->connection()->fetchOne('SELECT id FROM games WHERE slug = ?', [$slug]);
        self::assertIsInt($id);

        return $id;
    }

    private function blockContent(string $code, string $language): string
    {
        $content = $this->connection()->fetchOne('SELECT content FROM cms_content_blocks WHERE code = ?', [$code]);
        self::assertIsString($content);
        $decoded = json_decode($content, true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);
        self::assertIsString($decoded[$language] ?? null);

        return $decoded[$language];
    }

    private function snapshot(int $gameId): string
    {
        return json_encode([
            $this->connection()->fetchAllAssociative('SELECT slug, name, position, is_active FROM games WHERE id = ?', [$gameId]),
            $this->connection()->fetchAllAssociative('SELECT * FROM attribute_templates WHERE game_id = ? ORDER BY id', [$gameId]),
            $this->connection()->fetchAllAssociative('SELECT * FROM server_groups WHERE game_id = ? ORDER BY id', [$gameId]),
            $this->connection()->fetchAllAssociative('SELECT * FROM servers WHERE game_id = ? ORDER BY id', [$gameId]),
        ], \JSON_THROW_ON_ERROR);
    }

    private function rows(string $table, string $where = 'true'): int
    {
        $value = $this->connection()->fetchOne(\sprintf('SELECT COUNT(*) FROM %s WHERE %s', $table, $where));
        self::assertIsScalar($value);

        return (int) $value;
    }
}
