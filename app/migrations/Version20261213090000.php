<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261213090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add specialty, study year and grading scale to existing groups; allow groups without a curator.';
    }

    public function up(Schema $schema): void
    {
        $groups = $schema->getTable('groups');
        $groups->addColumn('specialty', 'string', ['length' => 160, 'default' => '']);
        $groups->addColumn('year', 'integer', ['notnull' => false]);
        $groups->addColumn('grading_scale', 'integer', ['default' => 12]);
        $groups->getColumn('curator_id')->setNotnull(false);
    }

    public function down(Schema $schema): void
    {
        $this->abortIf((int) $this->connection->fetchOne('SELECT COUNT(*) FROM '.$this->connection->getDatabasePlatform()->quoteIdentifier('groups').' WHERE curator_id IS NULL') > 0,
            'Assign curators to all groups before rolling back this migration.');
        $groups = $schema->getTable('groups');
        $groups->dropColumn('specialty');
        $groups->dropColumn('year');
        $groups->dropColumn('grading_scale');
        $groups->getColumn('curator_id')->setNotnull(true);
    }
}
