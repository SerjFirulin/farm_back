<?php

declare(strict_types=1);

namespace App\Tests\Functional\Seeding;

use App\Tests\Functional\Catalog\CatalogAdminTestCase;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\Version\Version;

/**
 * Data migration of T-138: seven games are switched off and their published news become drafts; down brings back only
 * what the migration changed. The SQL of the migration runs on the test data directly.
 */
final class HiddenGamesMigrationTest extends CatalogAdminTestCase
{
    use GamesBeforeT118;

    private const string MIGRATION = 'DoctrineMigrations\Version20261214170000';

    private const string OLD = '2026-12-11 09:28:15';

    private int $rust;

    protected function setUp(): void
    {
        parent::setUp();

        $this->request('PUT', '/api/v1/admin/settings', ['site_url' => 'https://example.com'], $this->administratorToken());
        self::assertResponseIsSuccessful();
        $this->createGamesBeforeT118();
        $this->rust = $this->createGame('rust');
        $this->admin('POST', '/api/v1/admin/content-blocks', ['code' => 'seo_game_rust', 'title' => ['ru' => 'Об игре'], 'content' => ['ru' => 'Описание', 'en' => 'Description']]);
        self::assertResponseStatusCodeSame(201);
    }

    public function testGamesAndTheirNewsLeaveTheSite(): void
    {
        $aion = $this->createGame('aion-2');
        $lineage = $this->gameId('lineage-2');
        $published = $this->news($this->rust, 'published', '-1 day');
        $scheduled = $this->news($this->rust, 'published', '+1 day');
        $draft = $this->news($this->rust, 'draft', '-2 days');
        $aionNews = $this->news($aion, 'published', '-1 day');
        $lineageNews = $this->news($lineage, 'published', '-1 day');
        $common = $this->news(null, 'published', '-1 day');

        $this->migrate('up');
        static::getContainer()->get('app.tagged_cache')->clear();

        $this->request('GET', '/api/v1/games');
        self::assertSame(['lineage-2', 'poe2'], array_column($this->data(), 'slug'));
        foreach (['/api/v1/games/rust', '/api/v1/games/rust/catalog', '/api/v1/games/aion-2', '/api/v1/seo?page=game&slug=rust', '/api/v1/news?game=rust', '/api/v1/news/'.$published, '/api/v1/news/'.$aionNews] as $uri) {
            $this->request('GET', $uri);
            self::assertResponseStatusCodeSame(404, $uri);
        }

        $this->request('GET', '/api/v1/news');
        self::assertSame([$common, $lineageNews], array_column($this->data(), 'id'));
        $this->request('GET', '/api/v1/content-blocks');
        self::assertSame([], $this->data());

        $this->request('GET', '/api/v1/seo/sitemap.xml');
        $sitemap = (string) $this->client->getResponse()->getContent();
        self::assertStringNotContainsString('/games/rust', $sitemap);
        self::assertStringNotContainsString('/news/'.$published.'<', $sitemap);
        self::assertStringContainsString('/news/'.$lineageNews.'<', $sitemap);

        self::assertSame(
            [[$published, 'draft'], [$scheduled, 'draft'], [$draft, 'draft'], [$aionNews, 'draft'], [$lineageNews, 'published'], [$common, 'published']],
            $this->newsStates(),
        );
        self::assertSame([['lineage-2', true], ['poe2', true], ['rust', false], ['aion-2', false]], $this->gameStates(), 'Rows stay; the admin panel shows them switched off.');
    }

    public function testRepeatedRunChangesNothing(): void
    {
        $this->news($this->rust, 'published', '-1 day');
        $this->migrate('up');
        $this->connection()->executeStatement('UPDATE games SET updated_at = ?', [self::OLD]);
        $this->connection()->executeStatement('UPDATE news SET updated_at = ?', [self::OLD]);

        $this->migrate('up');

        self::assertSame(0, $this->connection()->fetchOne('SELECT count(*) FROM games WHERE updated_at <> ?', [self::OLD]));
        self::assertSame(0, $this->connection()->fetchOne('SELECT count(*) FROM news WHERE updated_at <> ?', [self::OLD]));
    }

    public function testDownBringsBackOnlyWhatTheMigrationChanged(): void
    {
        $hidden = $this->createGame('minecraft');
        $this->admin('PUT', '/api/v1/admin/games/'.$hidden, ['slug' => 'minecraft', 'name' => ['ru' => 'Minecraft'], 'position' => 3, 'is_active' => false]);
        self::assertResponseIsSuccessful();
        $published = $this->news($this->rust, 'published', '-1 day');
        $scheduled = $this->news($this->rust, 'published', '+1 day');
        $draft = $this->news($this->rust, 'draft', '-2 days');
        $edited = $this->news($this->rust, 'published', '-3 days');

        $this->migrate('up');
        $this->admin('PUT', '/api/v1/admin/news/'.$edited, ['title' => ['ru' => 'Правка'], 'content' => ['ru' => 'Текст'], 'status' => 'draft', 'game_id' => $this->rust]);
        self::assertResponseIsSuccessful();

        $this->migrate('down');
        static::getContainer()->get('app.tagged_cache')->clear();

        self::assertSame([[$published, 'published'], [$scheduled, 'published'], [$draft, 'draft'], [$edited, 'draft']], $this->newsStates());
        self::assertSame([['lineage-2', true], ['poe2', true], ['rust', true], ['minecraft', false]], $this->gameStates(), 'A game switched off before stays off.');
        $this->request('GET', '/api/v1/news/'.$published);
        self::assertResponseIsSuccessful();
        $this->request('GET', '/api/v1/content-blocks');
        self::assertSame(['seo_game_rust'], array_column($this->data(), 'code'));
    }

    public function testMissingGamesChangeNothing(): void
    {
        $this->connection()->executeStatement("DELETE FROM games WHERE slug = 'rust'");
        $lineageNews = $this->news($this->gameId('lineage-2'), 'published', '-1 day');

        $this->migrate('up');
        $this->migrate('down');

        self::assertSame([['lineage-2', true], ['poe2', true]], $this->gameStates());
        self::assertSame([[$lineageNews, 'published']], $this->newsStates());
    }

    private function news(?int $gameId, string $status, string $publishedAt): int
    {
        $this->admin('POST', '/api/v1/admin/news', [
            'title' => ['ru' => 'Новость', 'en' => 'News'],
            'content' => ['ru' => 'Текст', 'en' => 'Text'],
            'status' => $status,
            'published_at' => (new \DateTimeImmutable($publishedAt))->format(\DATE_ATOM),
            'game_id' => $gameId,
        ]);
        self::assertResponseStatusCodeSame(201, (string) $this->client->getResponse()->getContent());

        return $this->intAt($this->data(), 'id');
    }

    private function gameId(string $slug): int
    {
        $id = $this->connection()->fetchOne('SELECT id FROM games WHERE slug = ?', [$slug]);
        self::assertIsInt($id);

        return $id;
    }

    /**
     * @return list<array{0: mixed, 1: mixed}>
     */
    private function newsStates(): array
    {
        return array_map(static fn (array $row): array => [$row['id'], $row['status']], $this->connection()->fetchAllAssociative('SELECT id, status FROM news ORDER BY id'));
    }

    /**
     * @return list<array{0: mixed, 1: mixed}>
     */
    private function gameStates(): array
    {
        return array_map(static fn (array $row): array => [$row['slug'], $row['is_active']], $this->connection()->fetchAllAssociative('SELECT slug, is_active FROM games ORDER BY id'));
    }

    private function migrate(string $direction): void
    {
        $factory = static::getContainer()->get('doctrine.migrations.dependency_factory');

        // Loads the migration file; a fresh instance is needed because a migration that has run cannot add SQL again.
        $factory->getMigrationRepository()->getMigration(new Version(self::MIGRATION));
        $migration = $factory->getMigrationFactory()->createVersion(self::MIGRATION);

        if ('up' === $direction) {
            $migration->up(new Schema());
        } else {
            $migration->down(new Schema());
        }

        foreach ($migration->getSql() as $query) {
            $parameters = [];

            foreach ($query->getParameters() as $name => $value) {
                self::assertIsString($name);
                $parameters[$name] = $value;
            }

            $this->connection()->executeStatement($query->getStatement(), $parameters);
        }
    }
}
