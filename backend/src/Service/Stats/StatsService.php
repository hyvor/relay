<?php

namespace App\Service\Stats;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockAwareTrait;

/**
 * Stats serve two different purposes, and count two different things:
 *
 * 1. stats_recipient: what users see. Counts send recipients by their current status.
 *    A day is the day the recipient was added (the project called the API to queue the email).
 *    Attempts are not considered. One recipient is counted exactly once, in one status.
 *
 * 2. stats_attempt: internal monitoring and alerting, per IP and project.
 *    Counts attempts (send_attempt_recipients). A day is the day of the attempt.
 *    One recipient may have multiple attempts, and each attempt is counted.
 *
 * Both are re-counted from scratch for a day by rebuildDate(). The stats update job re-counts today
 * (and any day since the last run) plus the days flagged by markDateOutdated(), as the numbers of a
 * past day change when late events (async bounces, complaints, retries) arrive.
 */
class StatsService
{
    use ClockAwareTrait;

    public function __construct(private EntityManagerInterface $em) {}

    /**
     * Flags the stats of the given day as outdated, so the next stats update re-counts that day.
     * Today is skipped, since it is always re-counted.
     */
    public function markDateOutdated(\DateTimeInterface $date): void
    {
        $statDate = $date->format('Y-m-d');

        if ($statDate >= $this->now()->format('Y-m-d')) {
            return;
        }

        $this->em->getConnection()->executeStatement(
            'INSERT INTO stats_outdated_dates (stat_date) VALUES (:statDate) ON CONFLICT DO NOTHING',
            ['statDate' => $statDate]
        );
    }

    /**
     * @return string[] Y-m-d dates flagged as outdated, not older than $minDate
     */
    public function getOutdatedDates(string $minDate): array
    {
        /** @var string[] $dates */
        $dates = $this->em->getConnection()->fetchFirstColumn(
            'SELECT stat_date FROM stats_outdated_dates WHERE stat_date >= :minDate',
            ['minDate' => $minDate]
        );

        return $dates;
    }

    /**
     * Re-counts all stats of the given day. Rows of the day are deleted and re-inserted.
     */
    public function rebuildDate(string $date): void
    {
        $nextDate = new \DateTimeImmutable($date)->modify('+1 day')->format('Y-m-d');

        $this->em->getConnection()->transactional(function (Connection $connection) use ($date, $nextDate) {
            // delete flag, so others can flag again while this is running
            $connection->executeStatement(
                'DELETE FROM stats_outdated_dates WHERE stat_date = :date',
                ['date' => $date]
            );

            $this->rebuildRecipientStats($connection, $date, $nextDate);
            $this->rebuildAttemptStats($connection, $date, $nextDate);
        });
    }

    /**
     * stats_recipient: send_recipients by status. The day is the day the recipient was added.
     *
     * - each recipient is counted in one status
     * - bounces are split by send_recipients.bounce_reason
     */
    private function rebuildRecipientStats(Connection $connection, string $date, string $nextDate): void
    {
        $connection->executeStatement('DELETE FROM stats_recipient WHERE stat_date = :date', ['date' => $date]);

        $connection->executeStatement(<<<SQL
            WITH
            recipients AS (
                SELECT
                    s.project_id,
                    COUNT(DISTINCT s.id) AS sends,
                    COUNT(sr.id) AS send_recipients,
                    COUNT(sr.id) FILTER (WHERE sr.status = 'queued') AS queued,
                    COUNT(sr.id) FILTER (WHERE sr.status = 'accepted') AS accepted,
                    COUNT(sr.id) FILTER (WHERE sr.status = 'deferred') AS deferred,
                    COUNT(sr.id) FILTER (WHERE sr.status = 'bounced' AND sr.bounce_reason = 'recipient') AS bounced_recipient,
                    COUNT(sr.id) FILTER (WHERE sr.status = 'bounced' AND sr.bounce_reason = 'infrastructure') AS bounced_infrastructure,
                    COUNT(sr.id) FILTER (WHERE sr.status = 'bounced' AND sr.bounce_reason = 'unknown') AS bounced_unknown,
                    COUNT(sr.id) FILTER (WHERE sr.status = 'complained') AS complained,
                    COUNT(sr.id) FILTER (WHERE sr.status = 'suppressed') AS suppressed,
                    COUNT(sr.id) FILTER (WHERE sr.status = 'failed') AS failed
                FROM sends s
                JOIN send_recipients sr ON sr.send_id = s.id
                WHERE s.created_at >= :date AND s.created_at < :nextDate
                GROUP BY s.project_id
            )
            INSERT INTO stats_recipient (
                project_id, stat_date,
                sends, send_recipients, queued,
                accepted, deferred, bounced_recipient, bounced_infrastructure, bounced_unknown, complained, suppressed, failed
            )
            SELECT
                project_id, :date,
                sends, send_recipients, queued,
                accepted, deferred, bounced_recipient, bounced_infrastructure, bounced_unknown, complained, suppressed, failed
            FROM recipients
        SQL, ['date' => $date, 'nextDate' => $nextDate]);
    }

    /**
     * stats_attempt: attempts (send_attempt_recipients) by IP and project. The day is the day of the attempt.
     * Each attempt is counted, so one recipient may be counted multiple times.
     */
    private function rebuildAttemptStats(Connection $connection, string $date, string $nextDate): void
    {
        $connection->executeStatement('DELETE FROM stats_attempt WHERE stat_date = :date', ['date' => $date]);

        $connection->executeStatement(<<<SQL
            INSERT INTO stats_attempt (
                ip_address_id, project_id, stat_date,
                attempted, accepted, deferred, bounced_recipient, bounced_infrastructure, bounced_unknown, failed
            )
            SELECT
                sa.ip_address_id,
                s.project_id,
                :date,
                COUNT(*),
                COUNT(*) FILTER (WHERE sar.status = 'accepted'),
                COUNT(*) FILTER (WHERE sar.status = 'deferred'),
                COUNT(*) FILTER (WHERE sar.status = 'bounced' AND sar.bounce_reason = 'recipient'),
                COUNT(*) FILTER (WHERE sar.status = 'bounced' AND sar.bounce_reason = 'infrastructure'),
                COUNT(*) FILTER (WHERE sar.status = 'bounced' AND sar.bounce_reason = 'unknown'),
                COUNT(*) FILTER (WHERE sar.status = 'failed')
            FROM send_attempt_recipients sar
            JOIN send_attempts sa ON sa.id = sar.send_attempt_id
            JOIN sends s ON s.id = sa.send_id
            WHERE sa.created_at >= :date AND sa.created_at < :nextDate
            GROUP BY sa.ip_address_id, s.project_id
        SQL, ['date' => $date, 'nextDate' => $nextDate]);
    }
}
