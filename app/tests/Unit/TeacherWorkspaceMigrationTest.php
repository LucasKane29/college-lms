<?php

namespace App\Tests\Unit;

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use DoctrineMigrations\Version20261214100000;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

require_once dirname(__DIR__, 2).'/migrations/Version20261214100000.php';

final class TeacherWorkspaceMigrationTest extends TestCase
{
    public function testPortableSqlCreatesOnlyTheTwoAuthorizedTables(): void
    {
        foreach (['pdo_mysql' => '8.0.36', 'pdo_pgsql' => '16.0', 'pdo_sqlite' => '3.40.0'] as $driver => $version) {
            $connection = DriverManager::getConnection(['driver' => $driver, 'serverVersion' => $version, 'memory' => true]);
            $migration = new Version20261214100000($connection, new NullLogger()); $migration->up(new Schema());
            $sql = implode(";\n", array_map(fn ($query) => $query->getStatement(), $migration->getSql()));
            self::assertSame(2, substr_count($sql, 'CREATE TABLE'));
            self::assertStringContainsString('CREATE TABLE assignments', $sql);
            self::assertStringContainsString('CREATE TABLE assignment_submissions', $sql);
            self::assertStringNotContainsString('TEMP', $sql);
            self::assertStringNotContainsString('DROP', $sql);
            self::assertStringContainsString('FOREIGN KEY (lesson_id)', $sql);
            if ($driver === 'pdo_sqlite') {
                $connection->executeStatement('PRAGMA foreign_keys=ON');
                foreach (['disciplines', 'tests', 'lessons', 'users'] as $table) $connection->executeStatement('CREATE TABLE '.$table.' (id INTEGER PRIMARY KEY)');
                $connection->insert('tests', ['id' => 1]);
                foreach ($migration->getSql() as $query) $connection->executeStatement($query->getStatement());
                self::assertSame(20, (int) $connection->fetchOne('SELECT time_limit_minutes FROM tests WHERE id=1'));
                $connection->insert('lessons', ['id' => 1]); $connection->insert('users', ['id' => 1]);
                $connection->insert('assignments', ['lesson_id' => 1, 'kind' => 'text', 'title' => 'Task', 'description' => '', 'deadline' => '2027-01-01 00:00:00', 'allowed_formats' => '', 'created_at' => '2026-12-14 00:00:00']);
                $connection->insert('assignment_submissions', ['assignment_id' => 1, 'student_id' => 1, 'submitted_at' => '2026-12-14 00:00:00']);
                $connection->executeStatement('DELETE FROM assignments WHERE id=1');
                self::assertSame(0, (int) $connection->fetchOne('SELECT COUNT(*) FROM assignment_submissions'));
                self::assertSame([], $connection->fetchAllAssociative('PRAGMA foreign_key_check'));
                $down = new Version20261214100000($connection, new NullLogger()); $down->down(new Schema());
                foreach ($down->getSql() as $query) $connection->executeStatement($query->getStatement());
                self::assertSame(['disciplines', 'lessons', 'tests', 'users'], $connection->createSchemaManager()->listTableNames());
                self::assertSame(1, (int) $connection->fetchOne('SELECT COUNT(*) FROM tests'));
            }
            $connection->close();
        }
    }
}
