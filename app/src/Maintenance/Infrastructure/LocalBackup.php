<?php

declare(strict_types=1);

namespace App\Maintenance\Infrastructure;

use App\Maintenance\Application\Backup;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Table;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;

/**
 * SQL dump of every table written with DBAL (the PHP image has no pg_dump) plus copies of the files to be deleted.
 * Layout: <directory>/<UTC time>/database.sql and <directory>/<UTC time>/uploads/<storage path>.
 *
 * Restore into a migrated schema: TRUNCATE every table RESTART IDENTITY CASCADE, then run database.sql with psql.
 */
final readonly class LocalBackup implements Backup
{
    public function __construct(
        private Connection $connection,
        private Filesystem $filesystem,
        private ClockInterface $clock,
        #[Autowire(param: 'app.cleanup_backup_directory')]
        private string $directory,
        #[Autowire(param: 'app.media_directory')]
        private string $mediaDirectory,
    ) {
    }

    public function create(array $mediaPaths): string
    {
        $target = rtrim($this->directory, '/').'/'.$this->clock->now()->setTimezone(new \DateTimeZone('UTC'))->format('Ymd-His');
        $this->filesystem->mkdir($target);

        $this->dumpDatabase($target.'/database.sql');

        foreach ($mediaPaths as $path) {
            $source = rtrim($this->mediaDirectory, '/').'/'.$path;

            if ($this->filesystem->exists($source)) {
                $this->filesystem->copy($source, $target.'/uploads/'.$path);
            }
        }

        return $target;
    }

    private function dumpDatabase(string $file): void
    {
        $handle = fopen($file, 'wb');

        if (false === $handle) {
            throw new \RuntimeException(\sprintf('Cannot write backup file "%s".', $file));
        }

        try {
            fwrite($handle, "-- Data dump made by app:cleanup:test-data. Restore: truncate all tables, then run this file with psql.\n");

            $schemaManager = $this->connection->createSchemaManager();

            foreach ($this->sortedByDependencies($schemaManager->listTables()) as $table) {
                $this->dumpTable($handle, $table);
            }
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param resource $handle
     */
    private function dumpTable($handle, Table $table): void
    {
        $name = $table->getObjectName()->toString();
        $quotedName = $this->connection->quoteSingleIdentifier($name);
        $columns = null;

        $rows = $this->connection->executeQuery(\sprintf('SELECT * FROM %s', $quotedName))->iterateAssociative();

        foreach ($rows as $row) {
            if (null === $columns) {
                $columns = implode(', ', array_map($this->connection->quoteSingleIdentifier(...), array_keys($row)));
            }

            fwrite($handle, \sprintf(
                "INSERT INTO %s (%s) OVERRIDING SYSTEM VALUE VALUES (%s);\n",
                $quotedName,
                $columns,
                implode(', ', array_map($this->literal(...), $row)),
            ));
        }

        if ($table->hasColumn('id')) {
            fwrite($handle, \sprintf(
                "SELECT setval(pg_get_serial_sequence('%1\$s', 'id'), COALESCE(MAX(id), 1), MAX(id) IS NOT NULL) FROM %1\$s;\n",
                $quotedName,
            ));
        }
    }

    private function literal(mixed $value): string
    {
        return match (true) {
            null === $value => 'NULL',
            \is_bool($value) => $value ? 'TRUE' : 'FALSE',
            \is_int($value), \is_float($value) => (string) $value,
            \is_string($value) => $this->connection->quote($value),
            default => throw new \LogicException(\sprintf('Backup does not support values of type %s.', get_debug_type($value))),
        };
    }

    /**
     * Parents go first, so the dump can be loaded with foreign keys enforced.
     *
     * @param list<Table> $tables
     *
     * @return list<Table>
     */
    private function sortedByDependencies(array $tables): array
    {
        $byName = [];

        foreach ($tables as $table) {
            $byName[$table->getObjectName()->toString()] = $table;
        }

        ksort($byName);

        $sorted = [];
        $visited = [];
        $visit = static function (string $name) use (&$visit, &$sorted, &$visited, $byName): void {
            if (\array_key_exists($name, $visited)) {
                return;
            }

            $visited[$name] = true;

            foreach ($byName[$name]->getForeignKeys() as $foreignKey) {
                $parent = $foreignKey->getReferencedTableName()->getUnqualifiedName()->toString();

                if ($parent !== $name && \array_key_exists($parent, $byName)) {
                    $visit($parent);
                }
            }

            $sorted[] = $byName[$name];
        };

        foreach (array_keys($byName) as $name) {
            $visit($name);
        }

        return $sorted;
    }
}
