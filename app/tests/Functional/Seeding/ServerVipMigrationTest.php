<?php

declare(strict_types=1);

namespace App\Tests\Functional\Seeding;

use App\Tests\Functional\Catalog\CatalogAdminTestCase;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\Version\Version;

/**
 * Migration of T-136: the column is_vip, false for the servers of the CS2 import from monitoringcs2.com. The test database
 * already has the column, so the migration runs down and up again inside a transaction that is rolled back.
 */
final class ServerVipMigrationTest extends CatalogAdminTestCase
{
    private const string MIGRATION = 'DoctrineMigrations\Version20261214150000';

    public function testOnlyServersOfTheCs2ImportLoseTheMark(): void
    {
        $cs2 = $this->createGame('cs2');
        $lineage = $this->createGame('lineage-2');
        $this->server($cs2, 'Imported', 'https://monitoringcs2.com/server/00000000-0000-4000-8000-000000000001');
        $this->server($cs2, 'Manual', 'https://example.com');
        $this->server($cs2, 'Mentions the source', 'https://example.com/?from=https://monitoringcs2.com/server/1');
        $this->server($lineage, 'Other game', 'https://monitoringcs2.com/server/00000000-0000-4000-8000-000000000002');

        $connection = $this->connection();
        $connection->beginTransaction();
        try {
            $this->migrate('down');
            self::assertNotContains('is_vip', array_keys((array) $connection->fetchAssociative('SELECT * FROM servers LIMIT 1')));

            $this->migrate('up');
            $marks = $connection->fetchAllKeyValue('SELECT name, is_vip FROM servers ORDER BY name');
        } finally {
            $connection->rollBack();
        }

        self::assertSame(['Imported' => false, 'Manual' => true, 'Mentions the source' => true, 'Other game' => true], $marks);
        self::assertSame(4, $connection->fetchOne('SELECT COUNT(*) FROM servers WHERE is_vip = true'), 'The rollback restored the column.');
    }

    private function server(int $gameId, string $name, string $url): void
    {
        $this->admin('POST', '/api/v1/admin/servers', ['game_id' => $gameId, 'name' => $name, 'url' => $url]);
        self::assertResponseStatusCodeSame(201);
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
