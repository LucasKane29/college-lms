<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261209090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add attendance, lesson_maks, modules and module_marks using user-approved table names.';
    }

    public function up(Schema $schema): void
    {
        $modules = $schema->createTable('modules');
        $modules->addColumn('id', 'integer', ['autoincrement' => true]);
        $modules->addColumn('discipline_id', 'integer');
        $modules->addColumn('title', 'string', ['length' => 100]);
        $modules->addColumn('start_lesson_id', 'integer');
        $modules->addColumn('end_lesson_id', 'integer');
        $modules->setPrimaryKey(['id']);
        $modules->addUniqueIndex(['discipline_id', 'end_lesson_id'], 'UNIQ_MODULE_END');
        $modules->addForeignKeyConstraint('disciplines', ['discipline_id'], ['id'], ['onDelete' => 'CASCADE']);
        $modules->addForeignKeyConstraint('lessons', ['start_lesson_id'], ['id'], ['onDelete' => 'CASCADE']);
        $modules->addForeignKeyConstraint('lessons', ['end_lesson_id'], ['id'], ['onDelete' => 'CASCADE']);

        foreach (['attendance' => ['lesson_id', 'lessons', 'present', 'boolean', 'UNIQ_ATTENDANCE_LESSON_STUDENT'],
            'lesson_maks' => ['lesson_id', 'lessons', 'grade', 'integer', 'UNIQ_LESSON_MARK_STUDENT'],
            'module_marks' => ['module_id', 'modules', 'grade', 'integer', 'UNIQ_MODULE_MARK_STUDENT']] as $name => [$foreign, $reference, $value, $type, $index]) {
            $table = $schema->createTable($name);
            $table->addColumn('id', 'integer', ['autoincrement' => true]);
            $table->addColumn($foreign, 'integer');
            $table->addColumn('student_id', 'integer');
            $table->addColumn($value, $type);
            $table->addColumn('updated_at', 'datetime_immutable');
            $table->setPrimaryKey(['id']);
            $table->addUniqueIndex([$foreign, 'student_id'], $index);
            $table->addForeignKeyConstraint($reference, [$foreign], ['id'], ['onDelete' => 'CASCADE']);
            $table->addForeignKeyConstraint('users', ['student_id'], ['id'], ['onDelete' => 'CASCADE']);
        }
    }

    public function down(Schema $schema): void
    {
        foreach (['module_marks', 'lesson_maks', 'attendance', 'modules'] as $name) $schema->dropTable($name);
    }
}
