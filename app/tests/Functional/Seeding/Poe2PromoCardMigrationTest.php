<?php

declare(strict_types=1);

namespace App\Tests\Functional\Seeding;

use App\Tests\Functional\Catalog\CatalogAdminTestCase;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\Version\Version;

/**
 * Data migration of T-134: the promo card of Path of Exile 2 that T-118 hid is back. The game is set up as on dev:
 * one server without a template in the group "poe2_new_league" (cards, limit 1). The SQL of the migrations runs on
 * the test data directly, in the order the database applies them.
 */
final class Poe2PromoCardMigrationTest extends CatalogAdminTestCase
{
    use GamesBeforeT118;

    private const string HIDE = 'DoctrineMigrations\Version20261214120000';
    private const string SHOW = 'DoctrineMigrations\Version20261214130000';

    private const string OLD = '2026-12-11 09:28:15';

    private int $poe;

    private int $group;

    protected function setUp(): void
    {
        parent::setUp();

        $this->request('PUT', '/api/v1/admin/settings', ['site_url' => 'https://example.com'], $this->administratorToken());
        self::assertResponseIsSuccessful();

        $this->createGamesBeforeT118();
        $poe = $this->connection()->fetchOne("SELECT id FROM games WHERE slug = 'poe2'");
        self::assertIsInt($poe);
        $this->poe = $poe;

        $this->admin('POST', '/api/v1/admin/server-groups', ['game_id' => $poe, 'code' => 'poe2_new_league', 'title' => ['ru' => 'Path of Exile 2', 'en' => 'Path of Exile 2'], 'display_mode' => 'cards', 'servers_limit' => 1]);
        self::assertResponseStatusCodeSame(201);
        $this->group = $this->intAt($this->data(), 'id');

        $this->admin('POST', '/api/v1/admin/servers', ['game_id' => $poe, 'name' => 'Path of Exile 2', 'url' => 'https://pathofexile2.com/ru/about', 'description' => ['ru' => 'Новая лига уже на пороге!', 'en' => 'A new league is coming!']]);
        self::assertResponseStatusCodeSame(201, (string) $this->client->getResponse()->getContent());
        $this->admin('POST', '/api/v1/admin/placements', $this->placementBody($this->intAt($this->data(), 'id'), $this->group));
        self::assertResponseStatusCodeSame(201);
    }

    public function testCardIsBackAfterTheT118Migration(): void
    {
        $this->assertCard(true, 'Before T-118.');

        $this->migrate(self::HIDE, 'up');
        $this->assertCard(false, 'T-118 hid the card.');

        $this->migrate(self::SHOW, 'up');
        $this->assertCard(true, 'T-134 shows it again.');

        $this->connection()->executeStatement('UPDATE server_groups SET updated_at = ?', [self::OLD]);
        $this->migrate(self::SHOW, 'up');
        self::assertSame(self::OLD, $this->connection()->fetchOne('SELECT updated_at FROM server_groups WHERE id = ?', [$this->group]), 'A repeated run changes nothing.');

        $this->migrate(self::SHOW, 'down');
        $this->assertCard(false, 'Down switches the group off again.');
    }

    public function testOnlyThePromoGroupOfPoe2IsSwitchedOn(): void
    {
        $this->admin('POST', '/api/v1/admin/server-groups', ['game_id' => $this->poe, 'code' => 'other', 'title' => ['ru' => 'Другая'], 'is_active' => false]);
        self::assertResponseStatusCodeSame(201);
        $lineage = $this->connection()->fetchOne("SELECT id FROM games WHERE slug = 'lineage-2'");
        $this->admin('POST', '/api/v1/admin/server-groups', ['game_id' => $lineage, 'code' => 'poe2_new_league', 'title' => ['ru' => 'Чужая'], 'is_active' => false]);
        self::assertResponseStatusCodeSame(201);
        $this->migrate(self::HIDE, 'up');

        $this->migrate(self::SHOW, 'up');

        self::assertSame(
            [['poe2', 'poe2_new_league', true], ['poe2', 'other', false], ['lineage-2', 'poe2_new_league', false]],
            array_map(
                static fn (array $row): array => [$row['slug'], $row['code'], $row['is_active']],
                $this->connection()->fetchAllAssociative('SELECT g.slug, s.code, s.is_active FROM server_groups s JOIN games g ON g.id = s.game_id ORDER BY s.id'),
            ),
        );
    }

    public function testMissingGameOrGroupChangesNothing(): void
    {
        $this->migrate(self::HIDE, 'up');
        $this->connection()->executeStatement("UPDATE games SET slug = 'poe2-old' WHERE id = ?", [$this->poe]);

        $this->migrate(self::SHOW, 'up');
        self::assertFalse($this->connection()->fetchOne('SELECT is_active FROM server_groups WHERE id = ?', [$this->group]), 'No game poe2: nothing changes.');

        $this->connection()->executeStatement("UPDATE games SET slug = 'poe2' WHERE id = ?", [$this->poe]);
        $this->connection()->executeStatement('DELETE FROM placements');
        $this->connection()->executeStatement('DELETE FROM server_groups');
        $this->migrate(self::SHOW, 'up');
        $this->migrate(self::SHOW, 'down');
        self::assertSame(0, $this->connection()->fetchOne('SELECT count(*) FROM server_groups'), 'No group: nothing to do.');
    }

    /**
     * The game page as the frontend gets it: the card in the catalog, servers_total, robots and the sitemap.
     */
    private function assertCard(bool $shown, string $message): void
    {
        static::getContainer()->get('app.tagged_cache')->clear();

        foreach (['ru' => 'Новая лига уже на пороге!', 'en' => 'A new league is coming!'] as $language => $description) {
            $this->request('GET', '/api/v1/games/poe2/catalog', headers: ['Accept-Language' => $language]);
            self::assertResponseIsSuccessful();
            $catalog = $this->data();
            self::assertSame($shown ? 1 : 0, $catalog['servers_total'], $message);

            $groups = $catalog['groups'];
            self::assertIsArray($groups);
            if (!$shown) {
                self::assertSame([], $groups, $message);

                continue;
            }

            self::assertCount(1, $groups, $message);
            self::assertIsArray($groups[0]);
            self::assertSame(['poe2_new_league', 'cards'], [$groups[0]['code'], $groups[0]['display_mode']], $message);
            self::assertIsArray($groups[0]['servers']);
            self::assertCount(1, $groups[0]['servers'], $message);
            self::assertIsArray($groups[0]['servers'][0]);
            $server = $groups[0]['servers'][0]['server'];
            self::assertIsArray($server);
            self::assertSame(['Path of Exile 2', 'https://pathofexile2.com/ru/about', $description], [$server['name'], $server['url'], $server['description']], $message);
        }

        // Without a description block and news the page is indexed only thanks to the card.
        $this->request('GET', '/api/v1/seo?page=game&slug=poe2');
        self::assertResponseIsSuccessful();
        self::assertSame($shown ? 'index,follow' : 'noindex,follow', $this->data()['robots'], $message);

        $this->request('GET', '/api/v1/seo/sitemap.xml');
        self::assertResponseIsSuccessful();
        $sitemap = (string) $this->client->getResponse()->getContent();
        foreach (['ru', 'en'] as $language) {
            self::assertSame($shown, str_contains($sitemap, '<loc>https://example.com/'.$language.'/games/poe2</loc>'), $message.' sitemap '.$language);
        }
    }

    private function migrate(string $class, string $direction): void
    {
        $factory = static::getContainer()->get('doctrine.migrations.dependency_factory');

        // Loads the migration file; a fresh instance is needed because a migration that has run cannot add SQL again.
        $factory->getMigrationRepository()->getMigration(new Version($class));
        $migration = $factory->getMigrationFactory()->createVersion($class);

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
