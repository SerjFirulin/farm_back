<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261211142144 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'News: optional game, source link and import key.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE news ADD source_url VARCHAR(2048) DEFAULT NULL');
        $this->addSql('ALTER TABLE news ADD import_key VARCHAR(100) DEFAULT NULL');
        $this->addSql('ALTER TABLE news ADD game_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE news ADD CONSTRAINT FK_1DD39950E48FD905 FOREIGN KEY (game_id) REFERENCES games (id) ON DELETE SET NULL');
        $this->addSql('CREATE UNIQUE INDEX uniq_news_import_key ON news (import_key)');
        $this->addSql('CREATE INDEX IDX_1DD39950E48FD905 ON news (game_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE news DROP CONSTRAINT FK_1DD39950E48FD905');
        $this->addSql('DROP INDEX uniq_news_import_key');
        $this->addSql('DROP INDEX IDX_1DD39950E48FD905');
        $this->addSql('ALTER TABLE news DROP source_url');
        $this->addSql('ALTER TABLE news DROP import_key');
        $this->addSql('ALTER TABLE news DROP game_id');
    }
}
