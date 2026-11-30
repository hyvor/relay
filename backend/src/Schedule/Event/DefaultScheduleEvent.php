<?php

namespace App\Schedule\Event;

use Symfony\Component\Scheduler\Schedule;

readonly class DefaultScheduleEvent
{

    public function __construct(
        public Schedule $schedule
    ) {
    }

}
