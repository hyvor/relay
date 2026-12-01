<?php

namespace App\Service\Cloud\Billing;

use Doctrine\DBAL\Connection;
use Symfony\Component\Clock\ClockAwareTrait;

/**
 * Usage of an organization, to be compared with the limits of its license.
 */
class UsageService
{
    use ClockAwareTrait;

    public function __construct(private Connection $connection) {}

    /**
     * Emails (recipients) of the current month, from the stats tables.
     * The stats are updated periodically, so this may lag a little.
     */
    public function getEmailsUsageThisMonth(int $organizationId): int
    {
        $monthStart = $this->now()->modify('first day of this month')->format('Y-m-d');

        $result = $this->connection->fetchOne(
            <<<SQL
            SELECT SUM(sr.send_recipients)
            FROM stats_recipient sr
            JOIN projects p ON p.id = sr.project_id
            WHERE p.organization_id = :org
                AND sr.stat_date >= :start
            SQL,
            ['org' => $organizationId, 'start' => $monthStart]
        );

        return $this->toInt($result);
    }

    public function getProjectsUsage(int $organizationId): int
    {
        return $this->toInt($this->connection->fetchOne(
            'SELECT COUNT(*) FROM projects WHERE organization_id = :org',
            ['org' => $organizationId]
        ));
    }

    public function getDomainsUsage(int $organizationId): int
    {
        return $this->toInt($this->connection->fetchOne(
            'SELECT COUNT(*) FROM domains d JOIN projects p ON p.id = d.project_id WHERE p.organization_id = :org',
            ['org' => $organizationId]
        ));
    }

    /**
     * @return array{emails: int, projects: int, domains: int}
     */
    public function getUsage(int $organizationId): array
    {
        return [
            'emails' => $this->getEmailsUsageThisMonth($organizationId),
            'projects' => $this->getProjectsUsage($organizationId),
            'domains' => $this->getDomainsUsage($organizationId),
        ];
    }

    private function toInt(mixed $value): int
    {
        return is_numeric($value) ? (int)$value : 0;
    }
}
