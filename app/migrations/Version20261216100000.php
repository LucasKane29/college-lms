<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261216100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Keep published lessons available to newly enrolled groups independently of the schedule.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE lessons ADD COLUMN published BOOLEAN DEFAULT FALSE NOT NULL');
        $this->addSql('UPDATE lessons SET published = TRUE WHERE EXISTS (
            SELECT 1 FROM schedule WHERE schedule.topic_id = lessons.id AND schedule.discipline_id = lessons.discipline_id
        )');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE lessons DROP COLUMN published');
    }
}
