<?php

namespace App\Service\Cloud\Schedule;

use App\Schedule\Event\DefaultScheduleEvent;
use App\Service\Cloud\MeteredUsage\Message\ReportMeteredUsageMessage;
use Hyvor\Internal\InternalConfig;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Scheduler\RecurringMessage;

/**
 * Adds cloud-only tasks to the default schedule
 */
#[AsEventListener]
class CloudScheduleListener
{

    public function __construct(
        private InternalConfig $internalConfig,
    ) {
    }

    public function __invoke(DefaultScheduleEvent $event): void
    {
        if (!$this->internalConfig->getDeployment()->isCloud()) {
            return;
        }

        $event->schedule
            // metered usage: reports every day
            ->add(RecurringMessage::cron('15 0 * * *', new ReportMeteredUsageMessage()));
    }

}
