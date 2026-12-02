<?php

namespace App\Service\Cloud;

use App\Service\App\Config;
use App\Service\Send\EmailAddressFormat;
use App\Service\Send\Event\SendValidatingEvent;
use Hyvor\Internal\InternalConfig;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Mime\Address;

#[AsEventListener]
class SendValidatingListener
{

    public function __construct(
        private InternalConfig $internalConfig,
        private Config $config,
        private SendRestrictionService $sendRestrictionService,
        private OrganizationMemberService $organizationMemberService,
    ) {}

    public function __invoke(SendValidatingEvent $event): void
    {
        if (!$this->internalConfig->getDeployment()->isCloud()) {
            return;
        }

        $organizationId = $event->project->getOrganizationId();
        assert($organizationId !== null);

        $simulatorDomain = $this->config->getSimulatorDomain();

        $recipients = array_filter(
            $event->recipients,
            fn(Address $recipient) => strtolower(
                EmailAddressFormat::getDomainFromEmail($recipient->getAddress())
            ) !== $simulatorDomain
        );

        if (count($recipients) === 0 || !$this->sendRestrictionService->isRestricted($organizationId)) {
            return;
        }

        foreach ($recipients as $recipient) {
            if (!$this->organizationMemberService->isMember($organizationId, $recipient->getAddress())) {
                $event->error = "Emails can only be sent to @" . $simulatorDomain . " or members of your organization until your KYC is approved and your subscription is active";
                return;
            }
        }
    }
}
