<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * T-136: the VIP mark of a server. Servers placed by the administration (also the Lineage 2 import from l2oops.com) are
 * VIP; servers added by the CS2 import from monitoringcs2.com are not. That import stores the address of the server page
 * of the source as the server URL (Cs2ServerRecord::sourceUrl), so its servers are found by the URL prefix in the game cs2.
 *
 * The migration does not clear the cache: run "cache:pool:clear app.tagged_cache" after it.
 */
final class Version20261214150000 extends AbstractMigration
{
    private const string CS2_SLUG = 'cs2';
    private const string CS2_SOURCE_URL_PREFIX = 'https://monitoringcs2.com/server/';

    public function getDescription(): string
    {
        return 'T-136: servers.is_vip, false for the servers of the CS2 import from monitoringcs2.com.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE servers ADD is_vip BOOLEAN DEFAULT true NOT NULL');
        $this->addSql(
            'UPDATE servers SET is_vip = false WHERE url LIKE :prefix AND game_id = (SELECT id FROM games WHERE slug = :slug)',
            ['prefix' => self::CS2_SOURCE_URL_PREFIX.'%', 'slug' => self::CS2_SLUG],
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE servers DROP is_vip');
    }
}
