<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261213130000 extends AbstractMigration
{
    public function getDescription(): string { return 'Keep every scheduled lesson on its stored date and pair, removing weekly recurrence.'; }
    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE '.$this->connection->getDatabasePlatform()->quoteIdentifier('schedule').' DROP COLUMN repeat_weekly');
    }
    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE '.$this->connection->getDatabasePlatform()->quoteIdentifier('schedule').' ADD COLUMN repeat_weekly BOOLEAN DEFAULT FALSE NOT NULL');
    }
}
