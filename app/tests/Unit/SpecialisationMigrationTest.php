<?php

namespace App\Tests\Unit;

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use DoctrineMigrations\Version20261213110000;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

require_once dirname(__DIR__, 2).'/migrations/Version20261213110000.php';

final class SpecialisationMigrationTest extends TestCase
{
    public function testMySqlAndPostgreSqlPlansCreateOnlyTheRequestedTable(): void
    {
        foreach (['pdo_mysql' => '8.0.36', 'pdo_pgsql' => '16.0'] as $driver => $version) {
            $connection = DriverManager::getConnection(['driver' => $driver, 'serverVersion' => $version]);
            $schema = new \Doctrine\DBAL\Schema\Schema();
            $table = $schema->createTable('groups');
            $table->addColumn('id', 'integer');
            $table->addColumn('specialty', 'string', ['length' => 160]);
            $table->setPrimaryKey(['id']);
            $migration = new Version20261213110000($connection, new NullLogger());
            $migration->up($schema);
            $sql = implode(";\n", array_map(static fn ($query) => $query->getStatement(), $migration->getSql()));
            self::assertStringContainsString('CREATE TABLE specialisations', $sql);
            self::assertStringContainsString('FOREIGN KEY (specialisation_id)', $sql);
            self::assertStringContainsString('DROP COLUMN specialty', $sql);
            self::assertSame(1, substr_count($sql, 'CREATE TABLE'));
            $table->addColumn('specialisation_id', 'integer', ['notnull' => false]);
            $table->addIndex(['specialisation_id'], 'IDX_GROUP_SPECIALISATION');
            $table->addForeignKeyConstraint('specialisations', ['specialisation_id'], ['id'], ['onDelete' => 'RESTRICT'], 'FK_GROUP_SPECIALISATION');
            $table->dropColumn('specialty');
            $down = new Version20261213110000($connection, new NullLogger());
            $down->down($schema);
            $downSql = implode(";\n", array_map(static fn ($query) => $query->getStatement(), $down->getSql()));
            self::assertStringContainsString('ALTER TABLE '.$connection->getDatabasePlatform()->quoteIdentifier('groups'), $downSql);
            self::assertStringContainsString('DROP COLUMN specialisation_id', $downSql);
            self::assertStringContainsString('DROP TABLE specialisations', $downSql);
            $connection->close();
        }
    }

    public function testMigrationPreservesNamesAndGroupsAndCanBeReversedWithoutTemporaryTables(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $connection->executeStatement('PRAGMA foreign_keys = ON');
        $connection->executeStatement('CREATE TABLE groups (id INTEGER PRIMARY KEY AUTOINCREMENT, name VARCHAR(100) NOT NULL, specialty VARCHAR(160) NOT NULL DEFAULT \'\')');
        foreach ([['КН-21', ' Комп’ютерні науки '], ['КН-22', 'Комп’ютерні науки'], ['АГ-21', 'Агрономія'], ['Без спеціалізації', '']] as [$name, $specialty]) {
            $connection->insert('groups', ['name' => $name, 'specialty' => $specialty]);
        }
        $migration = new Version20261213110000($connection, new NullLogger());
        $migration->up($connection->createSchemaManager()->introspectSchema());
        foreach ($migration->getSql() as $query) {
            if (preg_match('/CREATE TABLE\s+(\w+)/i', $query->getStatement(), $match)) self::assertSame('specialisations', $match[1]);
            self::assertStringNotContainsString('TEMP', $query->getStatement());
            $connection->executeStatement($query->getStatement());
        }
        self::assertSame(2, (int) $connection->fetchOne('SELECT COUNT(*) FROM specialisations'));
        self::assertSame(4, (int) $connection->fetchOne('SELECT COUNT(*) FROM groups'));
        self::assertSame(2, (int) $connection->fetchOne('SELECT COUNT(*) FROM groups g JOIN specialisations s ON s.id = g.specialisation_id WHERE s.name = ?', ['Комп’ютерні науки']));
        self::assertNull($connection->fetchOne('SELECT specialisation_id FROM groups WHERE name = ?', ['Без спеціалізації']));
        self::assertFalse($connection->createSchemaManager()->introspectTable('groups')->hasColumn('specialty'));
        try {
            $connection->executeStatement('DELETE FROM specialisations WHERE name = ?', ['Агрономія']);
            self::fail('A specialisation used by groups cannot be deleted.');
        } catch (ForeignKeyConstraintViolationException) {}
        $connection->executeStatement('UPDATE specialisations SET name = ? WHERE name = ?', ['Прикладна агрономія', 'Агрономія']);
        $down = new Version20261213110000($connection, new NullLogger());
        $down->down($connection->createSchemaManager()->introspectSchema());
        foreach ($down->getSql() as $query) $connection->executeStatement($query->getStatement());
        self::assertSame('Прикладна агрономія', $connection->fetchOne('SELECT specialty FROM groups WHERE name = ?', ['АГ-21']));
        self::assertSame('', $connection->fetchOne('SELECT specialty FROM groups WHERE name = ?', ['Без спеціалізації']));
        self::assertSame([], $connection->fetchAllAssociative('PRAGMA foreign_key_check'));
        self::assertSame(['groups'], $connection->createSchemaManager()->listTableNames());
        $connection->close();
    }
}
