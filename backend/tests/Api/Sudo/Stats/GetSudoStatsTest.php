<?php

namespace App\Tests\Api\Sudo\Stats;

use App\Api\Sudo\Controller\SudoStatsController;
use App\Api\Sudo\Input\SudoStatsInput;
use App\Entity\Project;
use App\Service\Stats\SudoAnalyticsService;
use App\Tests\Case\WebTestCase;
use App\Tests\Factory\IpAddressFactory;
use App\Tests\Factory\ProjectFactory;
use App\Tests\Factory\ServerFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\Clock\Clock;

#[CoversClass(SudoStatsController::class)]
#[CoversClass(SudoAnalyticsService::class)]
#[CoversClass(SudoStatsInput::class)]
class GetSudoStatsTest extends WebTestCase
{
    private function insertProjectStats(
        Project $project,
        int $daysAgo,
        int $sendRecipients,
        int $accepted,
        int $bouncedRecipient,
        int $bouncedInfrastructure,
        int $complained,
    ): void {
        $this->em->getConnection()->executeStatement(
            <<<SQL
            INSERT INTO stats_recipient (
                project_id, stat_date,
                send_recipients, accepted, bounced_recipient, bounced_infrastructure, complained
            ) VALUES (
                :projectId, :statDate,
                :sendRecipients, :accepted, :bouncedRecipient, :bouncedInfrastructure, :complained
            )
            SQL,
            [
                'projectId' => $project->getId(),
                'statDate' => Clock::get()->now()->modify("-$daysAgo days")->format('Y-m-d'),
                'sendRecipients' => $sendRecipients,
                'accepted' => $accepted,
                'bouncedRecipient' => $bouncedRecipient,
                'bouncedInfrastructure' => $bouncedInfrastructure,
                'complained' => $complained,
            ]
        );
    }

    private function insertAttemptStats(
        int $ipAddressId,
        Project $project,
        int $daysAgo,
        int $attempted,
        int $accepted,
        int $deferred = 0,
        int $bouncedInfrastructure = 0,
    ): void {
        $this->em->getConnection()->executeStatement(
            <<<SQL
            INSERT INTO stats_attempt (
                ip_address_id, project_id, stat_date,
                attempted, accepted, deferred, bounced_infrastructure
            ) VALUES (
                :ipAddressId, :projectId, :statDate,
                :attempted, :accepted, :deferred, :bouncedInfrastructure
            )
            SQL,
            [
                'ipAddressId' => $ipAddressId,
                'projectId' => $project->getId(),
                'statDate' => Clock::get()->now()->modify("-$daysAgo days")->format('Y-m-d'),
                'attempted' => $attempted,
                'accepted' => $accepted,
                'deferred' => $deferred,
                'bouncedInfrastructure' => $bouncedInfrastructure,
            ]
        );
    }

    public function test_requires_sudo(): void
    {
        $this->sudoApi('GET', '/stats', createSudoUser: false);
        $this->assertResponseStatusCodeSame(403);
    }

    public function test_response_shape(): void
    {
        $this->sudoApi('GET', '/stats?period=7d');
        $this->assertResponseStatusCodeSame(200);

        $json = $this->getJson();
        $today = Clock::get()->now()->format('Y-m-d');

        $this->assertSame('7d', $json['period']);
        $this->assertSame($today, $json['end_date']);
        $this->assertSame(Clock::get()->now()->modify('-6 days')->format('Y-m-d'), $json['start_date']);
        $this->assertIsArray($json['totals']);
        $this->assertIsArray($json['previous_totals']);
        $this->assertSame(0, $json['totals']['send_recipients']);
        $this->assertSame(0, $json['totals']['projects']);
        $this->assertIsArray($json['totals']['rates']);
        $this->assertSame([], $json['ips']);
        $this->assertSame([], $json['projects']);
        $this->assertCount(7, $json['daily']);
    }

    public function test_totals_counts_and_bounce_breakdown(): void
    {
        $project = ProjectFactory::createOne();
        $this->insertProjectStats($project, 0, 100, 80, 5, 3, 2);

        $this->sudoApi('GET', '/stats');
        $totals = $this->getJson()['totals'];

        $this->assertSame(100, $totals['send_recipients']);
        $this->assertSame(80, $totals['accepted']);
        $this->assertSame(8, $totals['bounced']);
        $this->assertSame(5, $totals['bounced_recipient']);
        $this->assertSame(3, $totals['bounced_infrastructure']);
        $this->assertSame(2, $totals['complained']);
        $this->assertEquals(0.8, $totals['rates']['accepted']);
        $this->assertEquals(0.05, $totals['rates']['bounce_recipient']);
        $this->assertEquals(0.03, $totals['rates']['bounce_infrastructure']);
    }

    public function test_previous_totals_use_the_preceding_period(): void
    {
        $project = ProjectFactory::createOne();
        $this->insertProjectStats($project, 0, 10, 10, 0, 0, 0); // current (today)
        $this->insertProjectStats($project, 1, 40, 40, 0, 0, 0); // previous (yesterday)
        $this->insertProjectStats($project, 2, 90, 90, 0, 0, 0); // before previous

        $this->sudoApi('GET', '/stats?period=today');
        $json = $this->getJson();

        $this->assertSame(10, $json['totals']['send_recipients']);
        $this->assertSame(40, $json['previous_totals']['send_recipients']);
    }

    public function test_daily_fills_gaps_and_orders_by_date(): void
    {
        $project = ProjectFactory::createOne();
        $this->insertProjectStats($project, 2, 30, 30, 0, 0, 0);
        $this->insertProjectStats($project, 0, 10, 8, 2, 0, 0);

        $this->sudoApi('GET', '/stats?period=7d');
        $daily = $this->getJson()['daily'];

        $this->assertCount(7, $daily);
        $dates = array_column($daily, 'date');
        $sorted = $dates;
        sort($sorted);
        $this->assertSame($sorted, $dates);

        $this->assertSame(0, $daily[0]['send_recipients']);
        $this->assertSame(30, $daily[4]['send_recipients']);
        $this->assertSame(0, $daily[5]['send_recipients']);
        $this->assertSame(10, $daily[6]['send_recipients']);
        $this->assertSame(2, $daily[6]['bounced']);
        $this->assertEquals(0.2, $daily[6]['rates']['bounce']);
    }

    public function test_daily_shows_at_least_7_days_for_today_period(): void
    {
        $this->sudoApi('GET', '/stats?period=today');
        $this->assertCount(7, $this->getJson()['daily']);
    }

    public function test_projects_sorted_by_volume_and_exclude_empty(): void
    {
        $small = ProjectFactory::createOne(['name' => 'Small']);
        $big = ProjectFactory::createOne(['name' => 'Big']);
        $none = ProjectFactory::createOne(['name' => 'None']);

        $this->insertProjectStats($small, 0, 10, 10, 0, 0, 0);
        $this->insertProjectStats($big, 0, 200, 150, 20, 0, 5);
        $this->insertProjectStats($none, 0, 0, 0, 0, 0, 0);

        $this->sudoApi('GET', '/stats');
        $projects = $this->getJson()['projects'];

        $this->assertCount(2, $projects);
        $this->assertSame($big->getId(), $projects[0]['id']);
        $this->assertSame('Big', $projects[0]['name']);
        $this->assertSame(200, $projects[0]['send_recipients']);
        $this->assertSame(20, $projects[0]['bounced']);
        $this->assertEquals(0.1, $projects[0]['rates']['bounce']);
        $this->assertEquals(round(5 / 155, 6), $projects[0]['rates']['complaint']);
        $this->assertSame($small->getId(), $projects[1]['id']);
    }

    public function test_projects_are_limited_to_the_period(): void
    {
        $project = ProjectFactory::createOne();
        $this->insertProjectStats($project, 5, 10, 10, 0, 0, 0);

        $this->sudoApi('GET', '/stats?period=today');
        $this->assertSame([], $this->getJson()['projects']);
    }

    public function test_ips(): void
    {
        $project = ProjectFactory::createOne();
        $server = ServerFactory::createOne(['hostname' => 'mx1.example.com']);
        $busy = IpAddressFactory::createOne([
            'server' => $server,
            'ip_address' => '1.1.1.1',
            'is_ptr_forward_valid' => true,
            'is_ptr_reverse_valid' => true,
        ]);
        $idle = IpAddressFactory::createOne([
            'server' => $server,
            'ip_address' => '2.2.2.2',
            'is_ptr_forward_valid' => true,
            'is_ptr_reverse_valid' => false,
        ]);

        $this->insertAttemptStats($busy->getId(), $project, 0, 100, 80, 10, 5);
        $this->insertAttemptStats($busy->getId(), $project, 8, 999, 999); // outside the period

        $this->sudoApi('GET', '/stats?period=7d');
        $ips = $this->getJson()['ips'];

        $this->assertCount(2, $ips);

        // ordered by attempts
        $this->assertSame('1.1.1.1', $ips[0]['ip']);
        $this->assertSame('mx1.example.com', $ips[0]['server']);
        $this->assertTrue($ips[0]['ptr_valid']);
        $this->assertSame(100, $ips[0]['attempted']);
        $this->assertSame(80, $ips[0]['accepted']);
        $this->assertEquals(0.8, $ips[0]['rates']['accepted']);
        $this->assertEquals(0.1, $ips[0]['rates']['deferred']);
        $this->assertEquals(0.05, $ips[0]['rates']['bounce_infrastructure']);

        // IPs without attempts are still listed
        $this->assertSame('2.2.2.2', $ips[1]['ip']);
        $this->assertFalse($ips[1]['ptr_valid']);
        $this->assertSame(0, $ips[1]['attempted']);
        $this->assertEquals(0.0, $ips[1]['rates']['accepted']);
    }

    public function test_custom_period(): void
    {
        $project = ProjectFactory::createOne();
        $this->insertProjectStats($project, 3, 10, 10, 0, 0, 0); // in range
        $this->insertProjectStats($project, 5, 20, 20, 0, 0, 0); // in the previous period
        $this->insertProjectStats($project, 9, 50, 50, 0, 0, 0); // outside

        $from = Clock::get()->now()->modify('-4 days')->format('Y-m-d');
        $to = Clock::get()->now()->modify('-2 days')->format('Y-m-d');

        $this->sudoApi('GET', "/stats?period=custom&from=$from&to=$to");
        $this->assertResponseStatusCodeSame(200);

        $json = $this->getJson();
        $this->assertSame('custom', $json['period']);
        $this->assertSame($from, $json['start_date']);
        $this->assertSame($to, $json['end_date']);
        $this->assertSame(10, $json['totals']['send_recipients']);
        $this->assertSame(20, $json['previous_totals']['send_recipients']);
        $this->assertCount(7, $json['daily']); // at least 7 days are shown for short ranges
    }

    public function test_custom_period_single_day(): void
    {
        $project = ProjectFactory::createOne();
        $this->insertProjectStats($project, 3, 10, 10, 0, 0, 0);
        $day = Clock::get()->now()->modify('-3 days')->format('Y-m-d');

        $this->sudoApi('GET', "/stats?period=custom&from=$day&to=$day");
        $this->assertResponseStatusCodeSame(200);
        $this->assertSame(10, $this->getJson()['totals']['send_recipients']);
    }

    public function test_custom_period_requires_from_and_to(): void
    {
        $this->sudoApi('GET', '/stats?period=custom');
        $this->assertResponseStatusCodeSame(422);
    }

    public function test_custom_period_requires_to(): void
    {
        $this->sudoApi('GET', '/stats?period=custom&from=2026-01-01');
        $this->assertResponseStatusCodeSame(422);
    }

    public function test_custom_period_from_after_to_fails(): void
    {
        $this->sudoApi('GET', '/stats?period=custom&from=2026-02-01&to=2026-01-01');
        $this->assertResponseStatusCodeSame(422);
    }

    public function test_custom_period_invalid_date_fails(): void
    {
        $this->sudoApi('GET', '/stats?period=custom&from=nope&to=2026-01-01');
        $this->assertResponseStatusCodeSame(422);
    }

    public function test_custom_period_max_range_allowed(): void
    {
        $this->sudoApi('GET', '/stats?period=custom&from=2025-01-01&to=2026-01-01');
        $this->assertResponseStatusCodeSame(200);
    }

    public function test_custom_period_over_max_range_fails(): void
    {
        $this->sudoApi('GET', '/stats?period=custom&from=2025-01-01&to=2026-01-02');
        $this->assertResponseStatusCodeSame(422);
    }

    public function test_gets_default_today(): void
    {
        ProjectFactory::createOne();

        $this->sudoApi('GET', '/stats');
        $this->assertResponseStatusCodeSame(200);

        $json = $this->getJson();
        $this->assertArrayHasKey('project_count', $json);
        $this->assertArrayHasKey('sends', $json);
        $this->assertArrayHasKey('bounce_rate', $json);
        $this->assertArrayHasKey('complaint_rate', $json);

        $this->assertSame(0, $json['project_count']);
        $this->assertSame(0, $json['sends']);
        $this->assertEquals(0.0, $json['bounce_rate']);
        $this->assertEquals(0.0, $json['complaint_rate']);
    }

    public function test_gets_7d(): void
    {
        $project = ProjectFactory::createOne();
        $this->insertProjectStats($project, 6, 10, 10, 0, 0, 0);
        $this->insertProjectStats($project, 7, 20, 20, 0, 0, 0);

        $this->sudoApi('GET', '/stats?period=7d');
        $this->assertResponseStatusCodeSame(200);

        $json = $this->getJson();
        $this->assertSame(1, $json['project_count']);
        $this->assertSame(10, $json['sends']);
    }

    public function test_gets_30d(): void
    {
        ProjectFactory::createOne();

        $this->sudoApi('GET', '/stats?period=30d');
        $this->assertResponseStatusCodeSame(200);
    }

    public function test_invalid_period_fails(): void
    {
        ProjectFactory::createOne();

        $this->sudoApi('GET', '/stats?period=invalid');
        $this->assertResponseStatusCodeSame(422);
    }

    public function test_today_only_includes_today(): void
    {
        $project = ProjectFactory::createOne();
        $this->insertProjectStats($project, 0, 10, 10, 0, 0, 0);
        $this->insertProjectStats($project, 1, 20, 20, 0, 0, 0);

        $this->sudoApi('GET', '/stats?period=today');
        $this->assertResponseStatusCodeSame(200);

        $json = $this->getJson();
        $this->assertSame(10, $json['sends']);
    }

    public function test_project_count_only_includes_projects_active_in_period(): void
    {
        $activeProject = ProjectFactory::createOne();
        $inactiveProject = ProjectFactory::createOne();

        $this->insertProjectStats($activeProject, 0, 10, 10, 0, 0, 0);
        $this->insertProjectStats($activeProject, 1, 10, 10, 0, 0, 0);
        $this->insertProjectStats($inactiveProject, 7, 10, 10, 0, 0, 0);

        $this->sudoApi('GET', '/stats?period=7d');
        $this->assertResponseStatusCodeSame(200);
        $this->assertSame(1, $this->getJson()['project_count']);
    }

    public function test_calculates_bounce_and_complaint_rates(): void
    {
        $project = ProjectFactory::createOne();
        $this->insertProjectStats($project, 0, 100, 80, 5, 3, 2);

        $this->sudoApi('GET', '/stats');
        $this->assertResponseStatusCodeSame(200);

        $json = $this->getJson();
        $this->assertSame(1, $json['project_count']);
        $this->assertSame(100, $json['sends']);
        $this->assertEquals(0.08, $json['bounce_rate']);
        $this->assertEquals(round(2 / 82, 6), $json['complaint_rate']);
    }

    public function test_aggregates_over_period(): void
    {
        $project = ProjectFactory::createOne();
        $this->insertProjectStats($project, 1, 50, 40, 2, 1, 1);
        $this->insertProjectStats($project, 0, 50, 40, 2, 1, 1);

        $this->sudoApi('GET', '/stats?period=7d');
        $this->assertResponseStatusCodeSame(200);

        $json = $this->getJson();
        $this->assertSame(1, $json['project_count']);
        $this->assertSame(100, $json['sends']);
        $this->assertEquals(0.06, $json['bounce_rate']);
        $this->assertEquals(round(2 / 82, 6), $json['complaint_rate']);
    }
}
