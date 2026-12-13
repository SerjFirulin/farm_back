<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261213095608 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Admin: trusted devices — generation of the account, flag in the log of failed sign-ins (T-079).';
    }

    public function up(Schema $schema): void
    {
        // Existing rows get the defaults: generation 0, earlier log records were made without a trusted device.
        $this->addSql('ALTER TABLE admin_sign_in_failures ADD trusted_device BOOLEAN DEFAULT false NOT NULL');
        $this->addSql('ALTER TABLE admin_users ADD trusted_device_generation INT DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE admin_sign_in_failures DROP trusted_device');
        $this->addSql('ALTER TABLE admin_users DROP trusted_device_generation');
    }
}
