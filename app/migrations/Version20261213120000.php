<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261213120000 extends AbstractMigration
{
    public function getDescription(): string { return 'Remove the unused discipline code field.'; }
    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE '.$this->connection->getDatabasePlatform()->quoteIdentifier('disciplines').' DROP COLUMN code');
    }
    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE '.$this->connection->getDatabasePlatform()->quoteIdentifier('disciplines')." ADD COLUMN code VARCHAR(20) DEFAULT '' NOT NULL");
    }
}
