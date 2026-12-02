<?php

namespace App\Service\Cloud;

use App\Service\App\Config;
use App\Entity\Project;
use App\Entity\Type\DomainStatus;
use App\Repository\DomainRepository;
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
        private DomainRepository $domainRepository,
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
            fn(Address $recipient) => $this->getRecipientDomain($recipient) !== $simulatorDomain
        );

        if (count($recipients) === 0 || !$this->sendRestrictionService->isRestricted($organizationId)) {
            return;
        }

        $verifiedDomains = $this->getVerifiedDomainNames(
            $event->project,
            array_map($this->getRecipientDomain(...), $recipients)
        );

        foreach ($recipients as $recipient) {
            if (!$this->isAllowedWhileRestricted($recipient, $organizationId, $verifiedDomains)) {
                $event->error = "Until your KYC is approved and your subscription is active, emails can only be sent to @" .
                    $simulatorDomain . ", your verified domains, or members of your organization";
                return;
            }
        }
    }

    /**
     * @param string[] $verifiedDomains
     */
    private function isAllowedWhileRestricted(Address $recipient, int $organizationId, array $verifiedDomains): bool
    {
        $isVerifiedDomain = in_array($this->getRecipientDomain($recipient), $verifiedDomains, true);

        return $isVerifiedDomain
            || $this->organizationMemberService->isMember($organizationId, $recipient->getAddress());
    }

    private function getRecipientDomain(Address $recipient): string
    {
        return strtolower(EmailAddressFormat::getDomainFromEmail($recipient->getAddress()));
    }

    /**
     * @param string[] $domainNames lowercase domain names
     * @return string[] lowercase names of the project's domains that are verified (can send emails)
     */
    private function getVerifiedDomainNames(Project $project, array $domainNames): array
    {
        if (count($domainNames) === 0) {
            return [];
        }

        $statuses = array_filter(DomainStatus::cases(), fn(DomainStatus $status) => $status->canSendEmails());

        /** @var array<array{domain: string}> $rows */
        $rows = $this->domainRepository->createQueryBuilder('d')
            ->select('d.domain')
            ->where('d.project = :project')
            ->andWhere('d.status IN (:statuses)')
            ->andWhere('LOWER(d.domain) IN (:domains)')
            ->setParameter('project', $project)
            ->setParameter('statuses', array_values($statuses))
            ->setParameter('domains', array_values(array_unique($domainNames)))
            ->getQuery()
            ->getArrayResult();

        return array_map(fn(array $row) => strtolower($row['domain']), $rows);
    }
}
