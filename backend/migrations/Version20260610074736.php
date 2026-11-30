<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260610074736 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create stats rollup tables';
    }

    public function up(Schema $schema): void
    {

        // recipient-level: send_recipients by their current status, per day the recipient was added
        $this->addSql("
            CREATE TABLE stats_recipient (
                project_id BIGINT NOT NULL REFERENCES projects(id) ON DELETE CASCADE,
                stat_date DATE NOT NULL,
                sends INT DEFAULT 0,
                send_recipients INT DEFAULT 0,
                queued INT DEFAULT 0,
                accepted INT DEFAULT 0,
                deferred INT DEFAULT 0,
                bounced_recipient INT DEFAULT 0,
                bounced_infrastructure INT DEFAULT 0,
                bounced_unknown INT DEFAULT 0,
                complained INT DEFAULT 0,
                suppressed INT DEFAULT 0,
                failed INT DEFAULT 0,
                PRIMARY KEY (project_id, stat_date)
            )
        ");

        // attempt-level: send_attempt_recipients per IP and project, per day of the attempt
        $this->addSql("
            CREATE TABLE stats_attempt (
                ip_address_id BIGINT NOT NULL REFERENCES ip_addresses(id) ON DELETE CASCADE,
                project_id BIGINT NOT NULL REFERENCES projects(id) ON DELETE CASCADE,
                stat_date DATE NOT NULL,
                attempted INT DEFAULT 0,
                accepted INT DEFAULT 0,
                deferred INT DEFAULT 0,
                bounced_recipient INT DEFAULT 0,
                bounced_infrastructure INT DEFAULT 0,
                bounced_unknown INT DEFAULT 0,
                failed INT DEFAULT 0,
                PRIMARY KEY (ip_address_id, project_id, stat_date)
            )
        ");

        // dates (of stats) that need to be re-counted by the next stats update
        $this->addSql("
            CREATE TABLE stats_outdated_dates (
                stat_date DATE NOT NULL PRIMARY KEY
            )
        ");

        // finding the last attempt of a recipient (async bounces, complaints, stats)
        $this->addSql('CREATE INDEX idx_send_attempt_recipients_send_recipient_id ON send_attempt_recipients (send_recipient_id)');

        // for DELETE of stats for rebuilding
        $this->addSql("CREATE INDEX idx_stats_recipient_stat_date ON stats_recipient (stat_date)");
        $this->addSql("CREATE INDEX idx_stats_attempt_stat_date ON stats_attempt (stat_date)");
    }

    public function down(Schema $schema): void {}
}
