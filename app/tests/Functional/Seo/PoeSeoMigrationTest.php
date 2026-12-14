<?php

declare(strict_types=1);

namespace App\Tests\Functional\Seo;

use App\Tests\Functional\Catalog\CatalogAdminTestCase;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\Version\Version;

/**
 * Data migration of T-071: the poe2 game is renamed to "Path of Exile 2" and its page gets the approved SEO texts.
 * The SQL of the migration runs on the test data directly; the list of applied migrations is not touched.
 */
final class PoeSeoMigrationTest extends CatalogAdminTestCase
{
    private const string MIGRATION = 'DoctrineMigrations\Version20261213210000';

    private const string OLD = '2026-12-11 09:28:15';

    private const array EXPECTED = [
        'ru' => [
            'meta_title' => 'Path of Exile 2: новости и обновления игры',
            'meta_description' => 'Новости Path of Exile 2 в каталоге игровых серверов: анонсы, патчи и обновления игры. Читайте краткие анонсы и открывайте полный текст.',
            'meta_keywords' => 'path of exile 2, poe 2, пое 2, новости path of exile 2, новости poe 2, патчи path of exile 2',
            'h1' => 'Path of Exile 2: новости игры',
        ],
        'en' => [
            'meta_title' => 'Path of Exile 2: Game News and Updates',
            'meta_description' => 'Path of Exile 2 news in the game server catalog: announcements, patches and game updates. Skim the short summaries and open the full story.',
            'meta_keywords' => 'path of exile 2, poe 2, path of exile 2 news, poe 2 news, path of exile 2 patch notes',
            'h1' => 'Path of Exile 2 News',
        ],
    ];

    public function testRenamesGameAndFillsSeoOfItsPage(): void
    {
        $poe = $this->insertGame('poe2', ['ru' => 'Пое', 'en' => 'Poe']);
        $lineage = $this->insertGame('lineage-2', ['ru' => 'Lineage 2', 'en' => 'Lineage 2']);
        $this->migrate('up');

        self::assertSame(['en' => 'Path of Exile 2', 'ru' => 'Path of Exile 2'], $this->gameName($poe));
        self::assertNotSame(self::OLD, $this->connection()->fetchOne('SELECT updated_at FROM games WHERE id = ?', [$poe]));
        self::assertSame(['en' => 'Lineage 2', 'ru' => 'Lineage 2'], $this->gameName($lineage));
        self::assertSame(['game:'.$poe], $this->connection()->fetchFirstColumn('SELECT page_key FROM seo_entries'));

        foreach (self::EXPECTED as $language => $expected) {
            $this->request('GET', '/api/v1/seo?page=game&slug=poe2', headers: ['Accept-Language' => $language]);
            self::assertResponseIsSuccessful();
            $seo = $this->data();
            self::assertEquals($expected, array_intersect_key($seo, $expected));
            self::assertSame([$seo['meta_title'], $seo['meta_description']], [$seo['og_title'], $seo['og_description']]);
            self::assertSame('noindex,follow', $seo['robots'], 'T-118: a game without servers, description and news is not indexed.');
        }

        self::assertNull($this->connection()->fetchOne('SELECT robots FROM seo_entries'), 'The migration sets no manual robots.');
    }

    public function testDownRestoresPreviousValuesAndRunsAgain(): void
    {
        $poe = $this->insertGame('poe2', ['ru' => 'Пое', 'en' => 'Poe']);
        $this->migrate('up');

        $this->migrate('down');

        self::assertSame(['en' => 'Poe', 'ru' => 'Пое'], $this->gameName($poe));
        self::assertSame(0, $this->seoEntries());

        $this->migrate('up');
        $this->migrate('down');
        $this->migrate('up');

        self::assertSame(['en' => 'Path of Exile 2', 'ru' => 'Path of Exile 2'], $this->gameName($poe));
        self::assertSame(1, $this->seoEntries());
        self::assertSame(self::EXPECTED['ru']['meta_title'], $this->seoField($poe, 'meta_title')['ru']);
    }

    public function testRepeatedUpChangesNothing(): void
    {
        $poe = $this->insertGame('poe2', ['ru' => 'Пое', 'en' => 'Poe']);
        $this->migrate('up');
        $this->connection()->executeStatement('UPDATE games SET updated_at = ?', [self::OLD]);
        $this->connection()->executeStatement('UPDATE seo_entries SET updated_at = ?', [self::OLD]);

        $this->migrate('up');

        self::assertSame(1, $this->seoEntries());
        self::assertSame(self::OLD, $this->connection()->fetchOne('SELECT updated_at FROM games WHERE id = ?', [$poe]));
        self::assertSame(self::OLD, $this->connection()->fetchOne('SELECT updated_at FROM seo_entries'));
    }

    public function testExistingEntryKeepsOtherFields(): void
    {
        $poe = $this->insertGame('poe2', ['ru' => 'Пое', 'en' => 'Poe']);
        $this->connection()->insert('seo_entries', [
            'page_key' => 'game:'.$poe,
            'page_type' => 'game',
            'game_id' => $poe,
            'robots' => 'noindex,follow',
            'updated_at' => self::OLD,
        ]);
        $this->migrate('up');

        self::assertSame(1, $this->seoEntries());
        self::assertSame(self::EXPECTED['en']['h1'], $this->seoField($poe, 'h1')['en']);
        self::assertSame('noindex,follow', $this->connection()->fetchOne('SELECT robots FROM seo_entries'));

        $this->migrate('down');

        self::assertSame(1, $this->seoEntries(), 'The entry existed before the migration.');
        self::assertSame(
            [null, null, null, null, 'noindex,follow'],
            $this->connection()->fetchNumeric('SELECT meta_title, meta_description, meta_keywords, h1, robots FROM seo_entries'),
        );
    }

    public function testDownKeepsValuesEditedAfterTheMigration(): void
    {
        $poe = $this->insertGame('poe2', ['ru' => 'Пое', 'en' => 'Poe']);
        $this->migrate('up');
        $this->connection()->executeStatement(
            'UPDATE games SET name = ? WHERE id = ?',
            [json_encode(['ru' => 'Path of Exile II', 'en' => 'Path of Exile II'], \JSON_THROW_ON_ERROR), $poe],
        );
        $this->connection()->executeStatement(
            'UPDATE seo_entries SET meta_title = ?',
            [json_encode(['ru' => 'Свой заголовок'], \JSON_THROW_ON_ERROR)],
        );

        $this->migrate('down');

        self::assertSame(['en' => 'Path of Exile II', 'ru' => 'Path of Exile II'], $this->gameName($poe));
        self::assertSame(['ru' => 'Свой заголовок'], $this->seoField($poe, 'meta_title'));
        self::assertSame(self::EXPECTED['ru']['h1'], $this->seoField($poe, 'h1')['ru']);
    }

    public function testWithoutTheGameNothingChanges(): void
    {
        $lineage = $this->insertGame('lineage-2', ['ru' => 'Lineage 2', 'en' => 'Lineage 2']);
        $this->migrate('up');

        self::assertSame(0, $this->seoEntries());
        self::assertSame(['en' => 'Lineage 2', 'ru' => 'Lineage 2'], $this->gameName($lineage));
        self::assertSame(self::OLD, $this->connection()->fetchOne('SELECT updated_at FROM games WHERE id = ?', [$lineage]));

        $this->migrate('down');

        self::assertSame(0, $this->seoEntries());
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
            self::assertSame([], $query->getTypes());
            $parameters = [];

            foreach ($query->getParameters() as $name => $value) {
                self::assertIsString($name);
                $parameters[$name] = $value;
            }

            $this->connection()->executeStatement($query->getStatement(), $parameters);
        }
    }

    /**
     * @param array<string, string> $name
     */
    private function insertGame(string $slug, array $name): int
    {
        $id = $this->connection()->fetchOne(
            'INSERT INTO games (slug, name, position, is_active, created_at, updated_at) VALUES (?, ?, 1, true, ?, ?) RETURNING id',
            [$slug, json_encode($name, \JSON_THROW_ON_ERROR), self::OLD, self::OLD],
        );
        self::assertIsInt($id);

        return $id;
    }

    /**
     * @return array<mixed>
     */
    private function gameName(int $gameId): array
    {
        return $this->decode($this->connection()->fetchOne('SELECT name FROM games WHERE id = ?', [$gameId]));
    }

    /**
     * @return array<mixed>
     */
    private function seoField(int $gameId, string $column): array
    {
        return $this->decode($this->connection()->fetchOne(
            \sprintf('SELECT %s FROM seo_entries WHERE page_key = ?', $column),
            ['game:'.$gameId],
        ));
    }

    private function seoEntries(): int
    {
        $count = $this->connection()->fetchOne('SELECT count(*) FROM seo_entries');
        self::assertIsInt($count);

        return $count;
    }

    /**
     * @return array<mixed>
     */
    private function decode(mixed $json): array
    {
        self::assertIsString($json);
        $decoded = json_decode($json, true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        return $decoded;
    }
}
