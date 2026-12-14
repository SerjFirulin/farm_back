<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Data only (T-134). The promo card of Path of Exile 2 is back: the group "poe2_new_league" of the game poe2, switched off
 * by step 1 of Version20261214120000 (T-118), is switched on again. A game like Path of Exile has no servers of its own:
 * its page shows the card of the current league, as it did before T-118. On a new database both migrations run in turn,
 * so the group ends up switched on.
 *
 * Safe to repeat and to run when the game or the group is missing (nothing changes). Down switches the group off again.
 * The migration does not clear the cache: run "cache:pool:clear app.tagged_cache" after it.
 */
final class Version20261214130000 extends AbstractMigration
{
    private const string POE_SLUG = 'poe2';
    private const string POE_PROMO_GROUP = 'poe2_new_league';

    public function getDescription(): string
    {
        return 'T-134: show the Path of Exile 2 promo card again (switch the group poe2_new_league back on).';
    }

    public function up(Schema $schema): void
    {
        $this->switchGroup(true);
    }

    public function down(Schema $schema): void
    {
        $this->switchGroup(false);
    }

    private function switchGroup(bool $active): void
    {
        $this->addSql(
            \sprintf(
                'UPDATE server_groups SET is_active = %1$s, updated_at = :now
                    WHERE code = :code AND is_active = NOT %1$s AND game_id = (SELECT id FROM games WHERE slug = :slug)',
                $active ? 'true' : 'false',
            ),
            ['code' => self::POE_PROMO_GROUP, 'slug' => self::POE_SLUG, 'now' => $this->now()],
        );
    }

    private function now(): string
    {
        return new \DateTimeImmutable('now', new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}
