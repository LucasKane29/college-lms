<?php

namespace App\Tests\Unit;

use Doctrine\DBAL\DriverManager;
use DoctrineMigrations\Version20261213130000;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

require_once dirname(__DIR__, 2).'/migrations/Version20261213130000.php';

final class ScheduleDateMigrationTest extends TestCase
{
    public function testRemovingRecurrencePreservesTheOriginalDateAndPair(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $connection->executeStatement('CREATE TABLE schedule (id INTEGER PRIMARY KEY, lesson_date DATE NOT NULL, pair_id INTEGER NOT NULL, repeat_weekly BOOLEAN DEFAULT FALSE NOT NULL)');
        $connection->insert('schedule', ['id' => 1, 'lesson_date' => '2026-12-14', 'pair_id' => 2, 'repeat_weekly' => 1]);
        $connection->insert('schedule', ['id' => 2, 'lesson_date' => '2026-12-21', 'pair_id' => 2, 'repeat_weekly' => 0]);
        $migration = new Version20261213130000($connection, new NullLogger());
        $migration->up($connection->createSchemaManager()->introspectSchema());
        foreach ($migration->getSql() as $query) $connection->executeStatement($query->getStatement());
        self::assertSame([['id' => 1, 'lesson_date' => '2026-12-14', 'pair_id' => 2], ['id' => 2, 'lesson_date' => '2026-12-21', 'pair_id' => 2]], $connection->fetchAllAssociative('SELECT * FROM schedule ORDER BY id'));
        self::assertSame(['schedule'], $connection->createSchemaManager()->listTableNames());
        $down = new Version20261213130000($connection, new NullLogger());
        $down->down($connection->createSchemaManager()->introspectSchema());
        foreach ($down->getSql() as $query) $connection->executeStatement($query->getStatement());
        self::assertSame(0, (int) $connection->fetchOne('SELECT SUM(repeat_weekly) FROM schedule'));
        $connection->close();
    }
}
