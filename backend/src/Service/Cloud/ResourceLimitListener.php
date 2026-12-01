<?php

namespace App\Service\Cloud;

use App\Service\Cloud\Billing\LicenseService;
use App\Service\Cloud\Billing\UsageService;
use App\Service\Domain\Event\DomainCreatingEvent;
use App\Service\Project\Event\ProjectCreatingEvent;
use Hyvor\Internal\Billing\License\RelayLicense;
use Hyvor\Internal\Bundle\Comms\Exception\CommsApiFailedException;
use Hyvor\Internal\InternalConfig;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Enforces the project and domain limits of the license on Cloud.
 * Both are organization-level limits (-1 = unlimited).
 */
class ResourceLimitListener
{
    public function __construct(
        private InternalConfig $internalConfig,
        private LicenseService $licenseService,
        private UsageService $usageService,
    ) {}

    #[AsEventListener]
    public function onProjectCreating(ProjectCreatingEvent $event): void
    {
        if ($event->isSystemProject || $event->organizationId <= 0) {
            return;
        }

        $event->error = $this->check(
            $event->organizationId,
            fn(RelayLicense $l) => $l->projects,
            fn() => $this->usageService->getProjectsUsage($event->organizationId),
            'projects',
        );
    }

    #[AsEventListener]
    public function onDomainCreating(DomainCreatingEvent $event): void
    {
        $organizationId = $event->project->getOrganizationId();

        if ($organizationId === null || $organizationId <= 0) {
            return;
        }

        $event->error = $this->check(
            $organizationId,
            fn(RelayLicense $l) => $l->domains,
            fn() => $this->usageService->getDomainsUsage($organizationId),
            'domains',
        );
    }

    /**
     * @param callable(RelayLicense): int $limitOf
     * @param callable(): int $usage
     * @return ?string error message, or null if allowed
     */
    private function check(int $organizationId, callable $limitOf, callable $usage, string $label): ?string
    {
        if (!$this->internalConfig->getDeployment()->isCloud()) {
            return null;
        }

        try {
            $license = $this->licenseService->getCachedLicense($organizationId)->license;
        } catch (CommsApiFailedException) {
            return 'Unable to verify your plan limits. Please try again later.';
        }

        $relayLicense = $license instanceof RelayLicense ? $license : RelayLicense::trial();
        $limit = $limitOf($relayLicense);

        if ($limit < 0) {
            return null;
        }

        if ($usage() >= $limit) {
            return "You have reached the maximum number of $label ($limit) allowed in your plan. " .
                'Please upgrade your plan to add more.';
        }

        return null;
    }
}
