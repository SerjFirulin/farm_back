<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Data only (T-138). Seven games leave the site: their games are switched off and their published news become drafts.
 * Rows are not deleted: switching a game on in the admin panel brings its page back, its news are published one by one
 * or by the down migration.
 *
 * The rows changed by up get updated_at = MARKER; down brings back exactly the rows that still carry it, so news that
 * were drafts before and rows edited after the migration stay as they are. Safe to repeat and to run when a game is
 * missing (nothing changes). The migration does not clear the cache: run "cache:pool:clear app.tagged_cache" after it.
 */
final class Version20261214170000 extends AbstractMigration
{
    private const array SLUGS = ['albion-online', 'black-desert', 'aion-2', 'minecraft', 'rust', 'gta-v-rp', 'world-of-warcraft'];

    /** A fixed moment before the migration was written: later edits never get it, and on dev no news or game had it. */
    private const string MARKER = '2026-12-14 00:00:00';

    public function getDescription(): string
    {
        return 'T-138: switch off 7 games without servers or leagues and unpublish their news.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            \sprintf("UPDATE news SET status = 'draft', updated_at = :marker WHERE status = 'published' AND game_id IN (SELECT id FROM games WHERE slug IN (%s))", self::slugList()),
            ['marker' => self::MARKER],
        );
        $this->addSql(
            \sprintf('UPDATE games SET is_active = false, updated_at = :marker WHERE is_active = true AND slug IN (%s)', self::slugList()),
            ['marker' => self::MARKER],
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql(
            \sprintf('UPDATE games SET is_active = true, updated_at = :now WHERE is_active = false AND updated_at = :marker AND slug IN (%s)', self::slugList()),
            ['marker' => self::MARKER, 'now' => $this->now()],
        );
        $this->addSql(
            \sprintf("UPDATE news SET status = 'published', updated_at = :now WHERE status = 'draft' AND updated_at = :marker AND game_id IN (SELECT id FROM games WHERE slug IN (%s))", self::slugList()),
            ['marker' => self::MARKER, 'now' => $this->now()],
        );
    }

    /**
     * The slugs are constants of this class, so they are written into the SQL as literals.
     */
    private static function slugList(): string
    {
        return implode(', ', array_map(static fn (string $slug): string => "'".$slug."'", self::SLUGS));
    }

    private function now(): string
    {
        return new \DateTimeImmutable('now', new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}
