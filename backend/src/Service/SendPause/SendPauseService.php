<?php

namespace App\Service\SendPause;

use App\Entity\OrganizationSendPause;
use App\Entity\Project;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockAwareTrait;

/**
 * Sudo can pause sending for a whole organization or for a single project.
 * While paused, the API refuses new sends (and retries).
 */
class SendPauseService
{
    use ClockAwareTrait;

    public function __construct(
        private EntityManagerInterface $em,
    ) {}

    /**
     * Called on every send API call, so it must stay cheap:
     * - the project flag is read from the already-loaded project (no query)
     * - the organization flag is a single primary-key lookup, without ORM hydration
     *
     * @return string|null error message when sending is paused, null otherwise
     */
    public function getSendPausedError(Project $project): ?string
    {
        if ($project->isSendPaused()) {
            return 'Sending is paused for this project. Please contact support.';
        }

        $organizationId = $project->getOrganizationId();
        if ($organizationId !== null && $this->isOrganizationPaused($organizationId)) {
            return 'Sending is paused for this organization. Please contact support.';
        }

        return null;
    }

    public function isOrganizationPaused(int $organizationId): bool
    {
        return $this->em->getConnection()->fetchOne(
            'SELECT 1 FROM organization_send_pauses WHERE organization_id = ?',
            [$organizationId],
        ) !== false;
    }

    public function getOrganizationPause(int $organizationId): ?OrganizationSendPause
    {
        return $this->em->getRepository(OrganizationSendPause::class)->find($organizationId);
    }

    /**
     * @param int[] $organizationIds
     * @return array<int, OrganizationSendPause> indexed by organization id
     */
    public function getOrganizationPauses(array $organizationIds): array
    {
        if ($organizationIds === []) {
            return [];
        }

        $pauses = $this->em->getRepository(OrganizationSendPause::class)->findBy([
            'organization_id' => array_values($organizationIds),
        ]);

        $result = [];
        foreach ($pauses as $pause) {
            $result[$pause->getOrganizationId()] = $pause;
        }
        return $result;
    }

    public function pauseOrganization(int $organizationId): OrganizationSendPause
    {
        $existing = $this->getOrganizationPause($organizationId);
        if ($existing !== null) {
            return $existing;
        }

        $pause = new OrganizationSendPause()
            ->setOrganizationId($organizationId)
            ->setCreatedAt($this->now());

        $this->em->persist($pause);
        $this->em->flush();

        return $pause;
    }

    public function resumeOrganization(int $organizationId): void
    {
        $this->em->createQueryBuilder()
            ->delete(OrganizationSendPause::class, 'p')
            ->where('p.organization_id = :organizationId')
            ->setParameter('organizationId', $organizationId)
            ->getQuery()
            ->execute();
    }

    public function pauseProject(Project $project): void
    {
        if ($project->isSendPaused()) {
            return;
        }

        $project->setSendPausedAt($this->now());
        $project->setUpdatedAt($this->now());
        $this->em->flush();
    }

    public function resumeProject(Project $project): void
    {
        if (!$project->isSendPaused()) {
            return;
        }

        $project->setSendPausedAt(null);
        $project->setUpdatedAt($this->now());
        $this->em->flush();
    }
}
