<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261109141254 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Index for the expiration job: active placements by expiration date.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE INDEX idx_placements_status_expires_at ON placements (status, expires_at)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX idx_placements_status_expires_at');
    }
}
