<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261213100000 extends AbstractMigration
{
    public function getDescription(): string { return 'Complete v0 person, discipline and schedule fields in existing tables.'; }

    public function up(Schema $schema): void
    {
        $users = $schema->getTable('users');
        $users->addColumn('position', 'string', ['length' => 120, 'default' => '']);
        $users->addColumn('department', 'string', ['length' => 160, 'default' => '']);
        $users->addColumn('photo_path', 'string', ['length' => 255, 'notnull' => false]);
        $disciplines = $schema->getTable('disciplines');
        $disciplines->addColumn('code', 'string', ['length' => 20, 'default' => '']);
        $disciplines->addColumn('room', 'string', ['length' => 80, 'default' => '']);
        $disciplines->addColumn('hours', 'integer', ['default' => 60]);
        $disciplines->addColumn('progress', 'integer', ['default' => 0]);
        $disciplines->addColumn('avg_score', 'float', ['notnull' => false]);
        $schedule = $schema->getTable('schedule');
        $schedule->addColumn('kind', 'string', ['length' => 30, 'default' => 'Лекція']);
        $schedule->addColumn('room', 'string', ['length' => 80, 'default' => '']);
        $schedule->addColumn('repeat_weekly', 'boolean', ['default' => false]);
    }

    public function down(Schema $schema): void
    {
        foreach (['users' => ['position', 'department', 'photo_path'],
            'disciplines' => ['code', 'room', 'hours', 'progress', 'avg_score'],
            'schedule' => ['kind', 'room', 'repeat_weekly']] as $name => $columns) {
            foreach ($columns as $column) $schema->getTable($name)->dropColumn($column);
        }
    }
}
