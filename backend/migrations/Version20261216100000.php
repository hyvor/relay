<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261216100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Adds send pausing for projects and organizations';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE projects ADD COLUMN send_paused_at TIMESTAMPTZ DEFAULT NULL");

        // a row exists only while sending is paused for the organization
        $this->addSql(
            <<<SQL
            CREATE TABLE organization_send_pauses (
                organization_id BIGINT PRIMARY KEY,
                created_at TIMESTAMPTZ NOT NULL
            )
            SQL
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql("DROP TABLE organization_send_pauses");
        $this->addSql("ALTER TABLE projects DROP COLUMN send_paused_at");
    }
}
