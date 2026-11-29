<?php

declare(strict_types=1);

namespace intranose\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261129141933 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add a is_club conversation attribute';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE orm_conversations ADD COLUMN is_club BOOLEAN DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TEMPORARY TABLE __temp__orm_conversations AS SELECT id, name, private_hash FROM orm_conversations');
        $this->addSql('DROP TABLE orm_conversations');
        $this->addSql('CREATE TABLE orm_conversations (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, name VARCHAR(255) NOT NULL, private_hash VARCHAR(255) DEFAULT NULL)');
        $this->addSql('INSERT INTO orm_conversations (id, name, private_hash) SELECT id, name, private_hash FROM __temp__orm_conversations');
        $this->addSql('DROP TABLE __temp__orm_conversations');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_26C716EB417A1606 ON orm_conversations (private_hash)');
    }
}
