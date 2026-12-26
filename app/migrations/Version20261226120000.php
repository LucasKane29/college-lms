<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261226120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Rename the lesson marks table while preserving existing grades.';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->rename($schema, 'lesson_maks', 'lesson_marks');
    }

    public function down(Schema $schema): void
    {
        $this->rename($schema, 'lesson_marks', 'lesson_maks');
    }

    private function rename(Schema $schema, string $source, string $target): void
    {
        $sourceExists = $schema->hasTable($source);
        $targetExists = $schema->hasTable($target);
        $this->abortIf($sourceExists === $targetExists, 'Expected exactly one of lesson_maks and lesson_marks to exist.');

        if ($sourceExists) {
            $this->addSql(sprintf('ALTER TABLE %s RENAME TO %s', $source, $target));
        }
    }
}
