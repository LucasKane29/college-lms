<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\Migrations\AbstractMigration;

/** Converts the existing text values into shared specialisations without rebuilding groups. */
final class Version20261213110000 extends AbstractMigration
{
    public function getDescription(): string { return 'Normalize group specialisations, preserving existing names and memberships.'; }

    public function up(Schema $schema): void
    {
        $platform = $this->connection->getDatabasePlatform();
        $groups = $platform->quoteIdentifier('groups');
        $table = new Table('specialisations');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('name', 'string', ['length' => 160]);
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['name'], 'UNIQ_SPECIALISATION_NAME');
        if (!$schema->hasTable('specialisations')) {
            foreach ($platform->getCreateTableSQL($table) as $sql) $this->addSql($sql);
        }

        $existingGroups = $schema->getTable('groups');
        // MySQL commits DDL implicitly, so a retry can encounter parts of this schema already in place.
        if (!$existingGroups->hasColumn('specialisation_id')) {
            $definition = $platform instanceof SQLitePlatform
                ? 'INTEGER DEFAULT NULL CONSTRAINT FK_GROUP_SPECIALISATION REFERENCES specialisations (id) ON DELETE RESTRICT'
                : 'INT DEFAULT NULL';
            $this->addSql('ALTER TABLE '.$groups.' ADD COLUMN specialisation_id '.$definition);
        }
        if (!$existingGroups->hasIndex('IDX_GROUP_SPECIALISATION')) {
            $this->addSql('CREATE INDEX IDX_GROUP_SPECIALISATION ON '.$groups.' (specialisation_id)');
        }
        if (!$platform instanceof SQLitePlatform && !$existingGroups->hasForeignKey('FK_GROUP_SPECIALISATION')) {
            $this->addSql('ALTER TABLE '.$groups.' ADD CONSTRAINT FK_GROUP_SPECIALISATION FOREIGN KEY (specialisation_id) REFERENCES specialisations (id) ON DELETE RESTRICT');
        }
        if (!$existingGroups->hasColumn('specialty')) return;

        // Use the collation of the new unique index for deduplication and lookup.
        $collation = $platform instanceof AbstractMySQLPlatform ? ' COLLATE utf8mb4_unicode_ci' : '';
        $name = 'TRIM(g.specialty)'.$collation;
        $this->addSql('INSERT INTO specialisations (name) SELECT DISTINCT '.$name.' FROM '.$groups.' g WHERE '.$name.' <> \'\' AND NOT EXISTS (SELECT 1 FROM specialisations s WHERE s.name = '.$name.')');
        $this->addSql('UPDATE '.$groups.' SET specialisation_id = (SELECT s.id FROM specialisations s WHERE s.name = TRIM('.$groups.'.specialty)'.$collation.')');
        $this->addSql('ALTER TABLE '.$groups.' DROP COLUMN specialty');
    }

    public function down(Schema $schema): void
    {
        $platform = $this->connection->getDatabasePlatform();
        $groups = $platform->quoteIdentifier('groups');
        $this->addSql('ALTER TABLE '.$groups.' ADD COLUMN specialty VARCHAR(160) DEFAULT \'\' NOT NULL');
        $this->addSql('UPDATE '.$groups.' SET specialty = COALESCE((SELECT s.name FROM specialisations s WHERE s.id = '.$groups.'.specialisation_id), \'\')');
        if ($platform instanceof SQLitePlatform) {
            $this->addSql('DROP INDEX IDX_GROUP_SPECIALISATION');
            $this->addSql('ALTER TABLE '.$groups.' DROP COLUMN specialisation_id');
        } else {
            foreach ($schema->getTable('groups')->getForeignKeys() as $foreignKey) {
                if (in_array('specialisation_id', $foreignKey->getLocalColumns(), true)) $this->addSql($platform->getDropForeignKeySQL($foreignKey->getName(), $groups));
            }
            $this->addSql($platform->getDropIndexSQL('IDX_GROUP_SPECIALISATION', $groups));
            $this->addSql('ALTER TABLE '.$groups.' DROP COLUMN specialisation_id');
        }
        $this->addSql('DROP TABLE specialisations');
    }

}
