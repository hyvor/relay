<?php

namespace App\Service\Cloud\Comms;

use App\Service\Cloud\Billing\LicenseService;
use App\Service\Queue\ProjectQueueResolver;
use Hyvor\Internal\Bundle\Comms\Event\FromCore\License\LicenseChanged;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener]
class LicenseChangedListener
{
    public function __construct(
        private LicenseService $licenseService,
        private ProjectQueueResolver $projectQueueResolver,
    ) {}

    public function __invoke(LicenseChanged $event): void
    {
        $this->licenseService->setLicense($event->getOrganizationId(), $event->getNewLicense());

        $this->projectQueueResolver->reassignProjectsOfOrganization($event->getOrganizationId());
    }
}
