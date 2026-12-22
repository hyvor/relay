<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261222100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add custom headers back to sends (required in webhooks and the API)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE sends ADD COLUMN headers JSONB NOT NULL DEFAULT '{}'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE sends DROP COLUMN headers');
    }
}
