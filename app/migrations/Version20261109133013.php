<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261109133013 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Catalog: drop placement prices; servers store attribute values only and get is_active; templates in use cannot be deleted. Assumes the servers table is empty.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE placements DROP price_amount');
        $this->addSql('ALTER TABLE placements DROP price_currency');
        $this->addSql('ALTER TABLE servers DROP CONSTRAINT fk_4f8af5f75da0fb8');
        $this->addSql('ALTER TABLE servers ADD attribute_values JSONB NOT NULL');
        $this->addSql('ALTER TABLE servers ADD custom_attributes JSONB NOT NULL');
        $this->addSql('ALTER TABLE servers ADD is_active BOOLEAN NOT NULL');
        $this->addSql('ALTER TABLE servers DROP attributes');
        $this->addSql('ALTER TABLE servers DROP filter_values');
        $this->addSql('ALTER TABLE servers ADD CONSTRAINT FK_4F8AF5F75DA0FB8 FOREIGN KEY (template_id) REFERENCES attribute_templates (id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE placements ADD price_amount INT NOT NULL');
        $this->addSql('ALTER TABLE placements ADD price_currency CHAR(3) NOT NULL');
        $this->addSql('ALTER TABLE servers DROP CONSTRAINT FK_4F8AF5F75DA0FB8');
        $this->addSql('ALTER TABLE servers ADD attributes JSONB NOT NULL');
        $this->addSql('ALTER TABLE servers ADD filter_values JSONB NOT NULL');
        $this->addSql('ALTER TABLE servers DROP attribute_values');
        $this->addSql('ALTER TABLE servers DROP custom_attributes');
        $this->addSql('ALTER TABLE servers DROP is_active');
        $this->addSql('ALTER TABLE servers ADD CONSTRAINT fk_4f8af5f75da0fb8 FOREIGN KEY (template_id) REFERENCES attribute_templates (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
    }
}
