<?php

declare(strict_types=1);

namespace App\Tests\Functional\Seeding;

use App\Tests\Functional\Catalog\CatalogAdminTestCase;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\Version\Version;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Data migration of T-118: the poe2 promo group is switched off and the templates of Rust, WoW and CS2 get the fields
 * of app/data/games/games.json (Rust and WoW: of Fixtures/games-t066.json since T-138). The SQL of the migration runs on the test data directly.
 *
 * @phpstan-type Field array{key: string, type: string, label: array<string, string>, required: bool, filterable: bool, position: int, options: list<array<string, mixed>>}
 */
final class GamesCleanupMigrationTest extends CatalogAdminTestCase
{
    use GamesBeforeT118;

    private const string MIGRATION = 'DoctrineMigrations\Version20261214120000';

    private const string OLD = '2026-12-11 09:28:15';

    private const array CHANGED = ['rust', 'world-of-warcraft', 'cs2'];

    /** @var array<string, mixed> templates as the import creates them from the current data file */
    private array $expected = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->createGamesBeforeT118();
        $this->importGames(null);
        $this->importT066Games();

        foreach (self::CHANGED as $slug) {
            $this->expected[$slug] = $this->fields($slug);
        }

        $this->restoreT066Templates();
    }

    public function testTemplatesGetTheFieldsOfTheDataFile(): void
    {
        $minecraft = $this->fields('minecraft');

        $this->migrate('up');

        foreach (self::CHANGED as $slug) {
            self::assertSame($this->expected[$slug], $this->fields($slug), $slug);
        }
        self::assertSame($minecraft, $this->fields('minecraft'), 'Other templates are not touched.');
        self::assertNotSame(self::OLD, $this->connection()->fetchOne("SELECT updated_at FROM attribute_templates WHERE name = 'CS2: сервер'"));

        $this->connection()->executeStatement('UPDATE attribute_templates SET updated_at = ?', [self::OLD]);
        $this->migrate('up');
        self::assertSame(0, $this->rowCount('SELECT count(*) FROM attribute_templates WHERE updated_at <> ?', [self::OLD]), 'A repeated run changes nothing.');
    }

    public function testTemplateUsedByServersIsLeftAsItIs(): void
    {
        $gameId = $this->connection()->fetchOne("SELECT id FROM games WHERE slug = 'cs2'");
        self::assertIsInt($gameId);
        $templateId = $this->connection()->fetchOne('SELECT id FROM attribute_templates WHERE game_id = ?', [$gameId]);
        $this->admin('POST', '/api/v1/admin/servers', ['game_id' => $gameId, 'template_id' => $templateId, 'name' => 'Manual', 'url' => 'https://example.com', 'attributes' => [['key' => 'ip', 'value' => ['ru' => '1.2.3.4:27015']], ['key' => 'tickrate', 'value' => '128']]]);
        self::assertResponseStatusCodeSame(201, (string) $this->client->getResponse()->getContent());
        $before = $this->fields('cs2');

        $this->migrate('up');

        self::assertSame($before, $this->fields('cs2'));
        self::assertSame($this->expected['rust'], $this->fields('rust'));
    }

    public function testPromoGroupOfPoe2IsSwitchedOffAndBackOn(): void
    {
        $poe = $this->connection()->fetchOne("SELECT id FROM games WHERE slug = 'poe2'");

        self::assertIsInt($poe);
        $this->admin('POST', '/api/v1/admin/server-groups', ['game_id' => $poe, 'code' => 'poe2_new_league', 'title' => ['ru' => 'Path of Exile 2'], 'display_mode' => 'cards']);
        self::assertResponseStatusCodeSame(201);
        $this->admin('POST', '/api/v1/admin/server-groups', ['game_id' => $poe, 'code' => 'other', 'title' => ['ru' => 'Другая']]);
        $minecraft = $this->connection()->fetchOne("SELECT id FROM games WHERE slug = 'minecraft'");
        $this->admin('POST', '/api/v1/admin/server-groups', ['game_id' => $minecraft, 'code' => 'poe2_new_league', 'title' => ['ru' => 'Чужая']]);
        self::assertResponseStatusCodeSame(201);

        $this->migrate('up');

        self::assertSame([['poe2_new_league', false], ['other', true]], $this->groupStates($poe));
        self::assertSame(1, $this->rowCount("SELECT count(*) FROM server_groups WHERE code = 'poe2_new_league' AND is_active = true"), 'A group of another game is not touched.');

        $this->migrate('down');

        self::assertSame([['poe2_new_league', true], ['other', true]], $this->groupStates($poe));
    }

    /**
     * Minecraft, Rust and World of Warcraft left the shipped data file in T-138; the fixture keeps their records as of T-118
     * (without descriptions), the logo is any valid one.
     */
    private function importT066Games(): void
    {
        $directory = sys_get_temp_dir().'/games-t066-'.bin2hex(random_bytes(4));
        mkdir($directory.'/logos', 0o775, true);
        copy(__DIR__.'/Fixtures/games-t066.json', $directory.'/games.json');
        foreach (['minecraft', 'rust', 'world-of-warcraft'] as $slug) {
            copy(__DIR__.'/../../../data/games/logos/cs2.png', $directory.'/logos/'.$slug.'.png');
        }

        try {
            $this->importGames($directory.'/games.json');
        } finally {
            (new Filesystem())->remove($directory);
        }
    }

    private function importGames(?string $file): void
    {
        $tester = new CommandTester((new Application($this->client->getKernel()))->find('app:import:games'));
        $tester->execute(['--execute' => true] + (null === $file ? [] : ['--file' => $file]));
        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
    }

    /**
     * The templates as T-066 created them: Rust with "official" and text rates, WoW with text rates, CS2 with tickrate and region.
     */
    private function restoreT066Templates(): void
    {
        $rust = $this->fields('rust');
        foreach ($rust as $index => $field) {
            if ('type' === $field['key']) {
                array_unshift($rust[$index]['options'], ['value' => 'official', 'label' => ['en' => 'Official', 'ru' => 'Официальный']]);
            }
            if ('rates' === $field['key']) {
                $rust[$index] = $this->textField('rates', 'Рейты', 'Rates', $field['position']);
            }
        }
        $this->saveFields('rust', $rust);

        $wow = $this->fields('world-of-warcraft');
        foreach ($wow as $index => $field) {
            if ('rates' === $field['key']) {
                $wow[$index] = $this->textField('rates', 'Рейты', 'Rates', $field['position']);
            }
        }
        $this->saveFields('world-of-warcraft', $wow);

        $this->saveFields('cs2', [
            ['required' => true] + $this->textField('ip', 'Адрес сервера', 'Server address', 10),
            ['key' => 'tickrate', 'type' => 'select', 'label' => ['en' => 'Tickrate', 'ru' => 'Тикрейт'], 'required' => false, 'filterable' => true, 'position' => 30, 'options' => [['value' => '64', 'label' => ['en' => '64', 'ru' => '64']], ['value' => '128', 'label' => ['en' => '128', 'ru' => '128']]]],
            $this->textField('map', 'Карта', 'Map', 40),
        ]);
        $this->connection()->executeStatement('UPDATE attribute_templates SET updated_at = ?', [self::OLD]);
    }

    /**
     * @return array<string, mixed>
     */
    private function textField(string $key, string $ru, string $en, int $position): array
    {
        return ['key' => $key, 'type' => 'text', 'label' => ['en' => $en, 'ru' => $ru], 'required' => false, 'filterable' => false, 'position' => $position, 'options' => []];
    }

    /**
     * @param list<mixed> $fields
     */
    private function saveFields(string $slug, array $fields): void
    {
        $this->connection()->executeStatement(
            'UPDATE attribute_templates SET fields = ? WHERE game_id = (SELECT id FROM games WHERE slug = ?)',
            [json_encode($fields, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE), $slug],
        );
    }

    /**
     * Fields with object keys sorted, so the comparison does not depend on how the column stores them.
     *
     * @return list<Field>
     */
    private function fields(string $slug): array
    {
        $json = $this->connection()->fetchOne('SELECT t.fields FROM attribute_templates t JOIN games g ON g.id = t.game_id WHERE g.slug = ?', [$slug]);
        self::assertIsString($json);
        /** @var list<Field> $fields the template fields as AttributeField::toArray() stores them */
        $fields = self::sorted(json_decode($json, true, 512, \JSON_THROW_ON_ERROR));

        return $fields;
    }

    /**
     * @param list<mixed> $parameters
     */
    private function rowCount(string $sql, array $parameters = []): int
    {
        $count = $this->connection()->fetchOne($sql, $parameters);
        self::assertIsInt($count);

        return $count;
    }

    private static function sorted(mixed $value): mixed
    {
        if (!\is_array($value)) {
            return $value;
        }

        $sorted = array_map(self::sorted(...), $value);
        if (!array_is_list($sorted)) {
            ksort($sorted);
        }

        return $sorted;
    }

    /**
     * @return list<array{0: mixed, 1: mixed}>
     */
    private function groupStates(int $gameId): array
    {
        return array_map(
            static fn (array $row): array => [$row['code'], $row['is_active']],
            $this->connection()->fetchAllAssociative('SELECT code, is_active FROM server_groups WHERE game_id = ? ORDER BY id', [$gameId]),
        );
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
