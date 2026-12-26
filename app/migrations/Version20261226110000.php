<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\Migrations\AbstractMigration;

final class Version20261226110000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Store LMS organizers and course rooms for Jitsi Meet.';
    }

    public function up(Schema $schema): void
    {
        $platform = $this->connection->getDatabasePlatform();
        $credentials = new Table('jitsi_credentials');
        $credentials->addColumn('user_id', 'integer');
        $credentials->setPrimaryKey(['user_id']);
        $credentials->addColumn('credential_id', 'string', ['length' => 32]);
        $credentials->addUniqueIndex(['credential_id']);
        $credentials->addColumn('created_at', 'datetime_immutable');
        $credentials->addForeignKeyConstraint('users', ['user_id'], ['id'], ['onDelete' => 'CASCADE']);

        foreach ($platform->getCreateTableSQL($credentials) as $sql) {
            $this->addSql($sql);
        }

        $this->addSql('ALTER TABLE disciplines ADD COLUMN jitsi_room VARCHAR(80) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE jitsi_credentials');
        $this->addSql('ALTER TABLE disciplines DROP COLUMN jitsi_room');
    }
}
