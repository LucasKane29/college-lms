<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261214100000 extends AbstractMigration
{
    public function getDescription(): string { return 'Teacher resources, assignment submissions and quiz settings'; }
    public function up(Schema $schema): void
    {
        $platform = $this->connection->getDatabasePlatform();
        $discipline = new \Doctrine\DBAL\Schema\Table('disciplines');
        $discipline->addColumn('video_conference_url', 'string', ['length' => 2048, 'notnull' => false]);
        $discipline->addColumn('literature', 'json', ['notnull' => false]);
        $tests = new \Doctrine\DBAL\Schema\Table('tests');
        $tests->addColumn('time_limit_minutes', 'integer', ['default' => 20]);
        $tests->addColumn('deadline', 'datetime_immutable', ['notnull' => false]);
        $tests->addColumn('shuffle_questions', 'boolean', ['default' => false]);
        $tests->addColumn('shuffle_answers', 'boolean', ['default' => false]);
        $tests->addColumn('created_at', 'datetime_immutable', ['notnull' => false]);
        foreach ([$discipline, $tests] as $table) foreach ($table->getColumns() as $column) {
            $this->addSql('ALTER TABLE '.$platform->quoteIdentifier($table->getName()).' ADD COLUMN '.$platform->getColumnDeclarationSQL($column->getName(), $column->toArray()));
        }
        $assignments = new \Doctrine\DBAL\Schema\Table('assignments');
        $assignments->addColumn('id', 'integer', ['autoincrement' => true]);
        $assignments->setPrimaryKey(['id']);
        $assignments->addColumn('lesson_id', 'integer');
        $assignments->addColumn('kind', 'string', ['length' => 10]);
        $assignments->addColumn('title', 'string', ['length' => 255]);
        $assignments->addColumn('description', 'text');
        $assignments->addColumn('deadline', 'datetime_immutable');
        $assignments->addColumn('allowed_formats', 'string', ['length' => 255]);
        $assignments->addColumn('created_at', 'datetime_immutable');
        $assignments->addForeignKeyConstraint('lessons', ['lesson_id'], ['id'], ['onDelete' => 'CASCADE']);
        $submissions = new \Doctrine\DBAL\Schema\Table('assignment_submissions');
        $submissions->addColumn('id', 'integer', ['autoincrement' => true]);
        $submissions->setPrimaryKey(['id']);
        $submissions->addColumn('assignment_id', 'integer');
        $submissions->addColumn('student_id', 'integer');
        $submissions->addColumn('reviewer_id', 'integer', ['notnull' => false]);
        $submissions->addColumn('content', 'text', ['notnull' => false]);
        $submissions->addColumn('storage_name', 'string', ['length' => 64, 'notnull' => false]);
        $submissions->addColumn('original_name', 'string', ['length' => 255, 'notnull' => false]);
        $submissions->addColumn('submitted_at', 'datetime_immutable');
        $submissions->addColumn('grade', 'integer', ['notnull' => false]);
        $submissions->addColumn('feedback', 'text', ['notnull' => false]);
        $submissions->addColumn('reviewed_at', 'datetime_immutable', ['notnull' => false]);
        $submissions->addUniqueIndex(['assignment_id', 'student_id'], 'UNIQ_ASSIGNMENT_STUDENT');
        $submissions->addForeignKeyConstraint('assignments', ['assignment_id'], ['id'], ['onDelete' => 'CASCADE']);
        $submissions->addForeignKeyConstraint('users', ['student_id'], ['id'], ['onDelete' => 'RESTRICT']);
        $submissions->addForeignKeyConstraint('users', ['reviewer_id'], ['id'], ['onDelete' => 'SET NULL']);
        foreach ([$assignments, $submissions] as $table) foreach ($platform->getCreateTableSQL($table) as $sql) $this->addSql($sql);
    }
    public function down(Schema $schema): void
    {
        $platform = $this->connection->getDatabasePlatform();
        $this->addSql($platform->getDropTableSQL('assignment_submissions')); $this->addSql($platform->getDropTableSQL('assignments'));
        foreach (['video_conference_url', 'literature'] as $column) $this->addSql('ALTER TABLE disciplines DROP COLUMN '.$platform->quoteIdentifier($column));
        foreach (['time_limit_minutes', 'deadline', 'shuffle_questions', 'shuffle_answers', 'created_at'] as $column) $this->addSql('ALTER TABLE tests DROP COLUMN '.$platform->quoteIdentifier($column));
    }
}
