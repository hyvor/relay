<?php

namespace App\Command\Dev;

use App\Tests\Factory\ProjectFactory;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * Seeds the stats rollup tables (stats_recipient, stats_attempt)
 * with realistic data for existing projects and IPs.
 *
 * @codeCoverageIgnore
 */
#[AsCommand(
    name: 'dev:seed:stats',
    description: 'Seeds the stats rollup tables with fake data for development purposes.'
)]
class DevSeedStatsCommand extends Command
{
    /**
     * Project health profiles:
     * [volume, recipient bounce, infra bounce, unknown bounce, defer, complaint (of accepted), suppressed, failed]
     */
    private const array PROFILES = [
        'healthy' => [1.0, 0.012, 0.001, 0.002, 0.03, 0.0002, 0.01, 0.001],
        'big' => [4.0, 0.018, 0.002, 0.002, 0.04, 0.0003, 0.015, 0.002],
        'sloppy' => [0.6, 0.065, 0.003, 0.004, 0.05, 0.0012, 0.04, 0.002],
        'spammy' => [0.4, 0.045, 0.002, 0.003, 0.06, 0.0045, 0.03, 0.003],
        'tiny' => [0.15, 0.01, 0.001, 0.001, 0.02, 0.0001, 0.005, 0.0],
    ];

    public function __construct(
        private Connection $connection,
        private KernelInterface $kernel,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('days', 'd', InputOption::VALUE_REQUIRED, 'Number of days to seed (including today)', '60');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        ini_set('memory_limit', '1024M');

        $env = $this->kernel->getEnvironment();
        if ($env !== 'dev' && $env !== 'test') {
            $output->writeln('<error>This command can only be run in the dev and test environments.</error>');
            return Command::FAILURE;
        }

        /** @var numeric-string|int $daysOption */
        $daysOption = $input->getOption('days');
        $days = max(1, (int) $daysOption);
        mt_srand(42); // deterministic

        /** @var int[] $ipIds */
        $ipIds = $this->connection->fetchFirstColumn('SELECT id FROM ip_addresses ORDER BY id');
        if (count($ipIds) === 0) {
            $output->writeln('<error>No IP addresses found. Run dev:seed first.</error>');
            return Command::FAILURE;
        }

        /** @var int[] $projectIds */
        $projectIds = $this->connection->fetchFirstColumn('SELECT id FROM projects ORDER BY id');
        $needed = 6;
        $created = 0;
        while (count($projectIds) < $needed) {
            $created++;
            $project = ProjectFactory::createOne(['name' => 'Stats Project ' . $created, 'organization_id' => 1]);
            $projectIds[] = $project->getId();
        }
        $projectIds = array_slice($projectIds, 0, 12);

        // assign profiles round-robin, making sure the interesting ones exist
        $profileNames = array_keys(self::PROFILES);
        $projects = [];
        foreach ($projectIds as $i => $id) {
            $projects[$id] = self::PROFILES[$profileNames[$i % count($profileNames)]];
        }

        // one IP is "bad": infrastructure bounces and deferrals (e.g. blocklisted)
        $badIpId = count($ipIds) > 1 ? $ipIds[count($ipIds) - 1] : null;

        $this->connection->executeStatement('DELETE FROM stats_attempt');
        $this->connection->executeStatement('DELETE FROM stats_recipient');

        $today = new \DateTimeImmutable('today');
        $rows = 0;

        $this->connection->beginTransaction();
        try {
            for ($d = $days - 1; $d >= 0; $d--) {
                $date = $today->modify("-$d days");
                $dateStr = $date->format('Y-m-d');
                $isWeekend = (int) $date->format('N') >= 6;
                // slow growth over time + weekend dip
                $trend = 0.6 + 0.4 * (($days - $d) / $days);
                $dayFactor = $trend * ($isWeekend ? 0.55 : 1.0);
                // a bad incident 3 days ago on the bad IP
                $incident = $d >= 1 && $d <= 3;

                foreach ($projects as $projectId => $p) {
                    [$volume, $bRecipient, $bInfra, $bUnknown, $defer, $complaint, $suppressed, $failed] = $p;

                    $recipients = (int) round(2500 * $volume * $dayFactor * $this->jitter(0.25));
                    if ($recipients < 1) {
                        continue;
                    }
                    $sends = max(1, (int) round($recipients / (1.0 + mt_rand(0, 30) / 100)));
                    $suppressedCount = (int) round($recipients * $suppressed * $this->jitter(0.3));
                    $attempted = $recipients - $suppressedCount;
                    $attempts = (int) round($attempted * (1.05 + $defer));

                    // split attempted across IPs (weighted)
                    $weights = [];
                    foreach ($ipIds as $k => $ipId) {
                        $weights[$ipId] = $k === 0 ? 3 : 1 + ($k % 2);
                    }
                    $weightSum = array_sum($weights);

                    $project = $this->emptyCounts();
                    $project['sends'] = $sends;
                    $project['send_recipients'] = $recipients;
                    $project['send_attempts'] = $attempts;
                    $project['suppressed'] = $suppressedCount;

                    foreach ($ipIds as $ipId) {
                        $ipAttempted = (int) round($attempted * $weights[$ipId] / $weightSum);
                        if ($ipAttempted < 1) {
                            continue;
                        }

                        $infra = $bInfra;
                        $deferRate = $defer;
                        if ($ipId === $badIpId) {
                            $infra = $incident ? 0.12 : $bInfra * 3;
                            $deferRate = $incident ? 0.25 : $defer * 1.5;
                        }

                        $ipc = $this->emptyCounts();
                        $ipc['sends'] = (int) round($sends * $weights[$ipId] / $weightSum);
                        $ipc['send_recipients'] = (int) round($recipients * $weights[$ipId] / $weightSum);
                        $ipc['send_attempts'] = (int) round($attempts * $weights[$ipId] / $weightSum);
                        $ipc['suppressed'] = (int) round($suppressedCount * $weights[$ipId] / $weightSum);
                        $ipc['attempted'] = $ipAttempted;
                        $ipc['bounced_recipient'] = $this->count($ipAttempted, $bRecipient);
                        $ipc['bounced_infrastructure'] = $this->count($ipAttempted, $infra);
                        $ipc['bounced_unknown'] = $this->count($ipAttempted, $bUnknown);
                        $ipc['deferred'] = $this->count($ipAttempted, $deferRate);
                        $ipc['failed'] = $this->count($ipAttempted, $failed);
                        $ipc['accepted'] = max(
                            0,
                            $ipAttempted - $ipc['bounced_recipient'] - $ipc['bounced_infrastructure']
                                - $ipc['bounced_unknown'] - $ipc['deferred'] - $ipc['failed']
                        );
                        $ipc['complained'] = $this->count($ipc['accepted'], $complaint);

                        // ip x project (attempts)
                        $this->insertAttempt($ipId, $projectId, $dateStr, $ipc);
                        $rows++;

                        // project stats count recipients by status: accepted is calculated below
                        foreach (['deferred', 'bounced_recipient', 'bounced_infrastructure', 'bounced_unknown', 'failed', 'complained'] as $f) {
                            $project[$f] += $ipc[$f];
                        }
                    }

                    // every recipient is in exactly one status (accepted does not include complained)
                    $project['accepted'] = max(
                        0,
                        $recipients - $project['suppressed'] - $project['deferred'] - $project['bounced_recipient']
                            - $project['bounced_infrastructure'] - $project['bounced_unknown']
                            - $project['failed'] - $project['complained']
                    );

                    $this->insertProject($projectId, $dateStr, $project);
                    $rows++;
                }
            }

            $this->connection->commit();
        } catch (\Throwable $e) {
            $this->connection->rollBack();
            throw $e;
        }

        $output->writeln(sprintf(
            '<info>Seeded %d stats rows for %d projects and %d IPs over %d days.</info>',
            $rows,
            count($projects),
            count($ipIds),
            $days
        ));

        return Command::SUCCESS;
    }

    private function jitter(float $amount): float
    {
        return 1.0 + (mt_rand(-1000, 1000) / 1000) * $amount;
    }

    private function count(int $of, float $rate): int
    {
        $expected = $of * $rate * $this->jitter(0.2);
        $floor = (int) floor($expected);
        // probabilistic rounding keeps tiny rates non-zero over time
        return $floor + (mt_rand(0, 1000) / 1000 < ($expected - $floor) ? 1 : 0);
    }

    /**
     * @return array<string, int>
     */
    private function emptyCounts(): array
    {
        return [
            'sends' => 0,
            'send_recipients' => 0,
            'send_attempts' => 0,
            'attempted' => 0,
            'queued' => 0,
            'accepted' => 0,
            'deferred' => 0,
            'bounced_recipient' => 0,
            'bounced_infrastructure' => 0,
            'bounced_unknown' => 0,
            'complained' => 0,
            'suppressed' => 0,
            'failed' => 0,
        ];
    }

    /** @param array<string, int> $c */
    private function insertProject(int $projectId, string $date, array $c): void
    {
        $data = ['project_id' => $projectId, 'stat_date' => $date];
        foreach ([
            'sends', 'send_recipients', 'queued', 'accepted', 'deferred', 'bounced_recipient',
            'bounced_infrastructure', 'bounced_unknown', 'complained', 'suppressed', 'failed',
        ] as $f) {
            $data[$f] = $c[$f];
        }
        $this->connection->insert('stats_recipient', $data);
    }

    /** @param array<string, int> $c */
    private function insertAttempt(int $ipId, int $projectId, string $date, array $c): void
    {
        $data = ['ip_address_id' => $ipId, 'project_id' => $projectId, 'stat_date' => $date];
        foreach ([
            'attempted', 'accepted', 'deferred', 'bounced_recipient', 'bounced_infrastructure',
            'bounced_unknown', 'failed',
        ] as $f) {
            $data[$f] = $c[$f];
        }
        $this->connection->insert('stats_attempt', $data);
    }
}
