<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261211124100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Server opening time (Moscow time); existing servers stay without time.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE servers ADD opening_time TIME(0) WITHOUT TIME ZONE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE servers DROP opening_time');
    }
}
