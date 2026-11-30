<?php

namespace App\Tests\Service\Cloud\Schedule;

use App\Schedule\DefaultSchedule;
use App\Schedule\Event\DefaultScheduleEvent;
use App\Service\Cloud\MeteredUsage\Message\ReportMeteredUsageMessage;
use App\Service\Cloud\Schedule\CloudScheduleListener;
use App\Tests\Case\KernelTestCase;
use Hyvor\Internal\Bundle\Testing\Scheduler\SchedulerTestingTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\Scheduler\Schedule;

#[CoversClass(CloudScheduleListener::class)]
#[CoversClass(DefaultScheduleEvent::class)]
class CloudScheduleListenerTest extends KernelTestCase
{

    use SchedulerTestingTrait;

    public function test_adds_nothing_when_not_cloud(): void
    {
        $this->setEnvVar('DEPLOYMENT', 'on-prem');

        $schedule = new Schedule();
        $this->getService(CloudScheduleListener::class)(new DefaultScheduleEvent($schedule));

        $this->assertCount(0, $schedule->getRecurringMessages());
    }

    public function test_adds_cloud_messages_when_cloud(): void
    {
        $this->setEnvVar('DEPLOYMENT', 'cloud');

        $schedule = new Schedule();
        $this->getService(CloudScheduleListener::class)(new DefaultScheduleEvent($schedule));

        $this->assertCount(1, $schedule->getRecurringMessages());
    }

    public function test_default_schedule_includes_cloud_messages_when_cloud(): void
    {
        $this->setEnvVar('DEPLOYMENT', 'cloud');

        $defaultSchedule = $this->getService(DefaultSchedule::class);

        $this->assertCount(1, $this->getMessagesOfType($defaultSchedule, ReportMeteredUsageMessage::class));
    }

    public function test_default_schedule_excludes_cloud_messages_when_not_cloud(): void
    {
        $this->setEnvVar('DEPLOYMENT', 'on-prem');

        $defaultSchedule = $this->getService(DefaultSchedule::class);

        $this->assertCount(0, $this->getMessagesOfType($defaultSchedule, ReportMeteredUsageMessage::class));
    }

}
