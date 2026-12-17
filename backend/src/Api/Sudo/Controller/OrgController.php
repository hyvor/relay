<?php

namespace App\Api\Sudo\Controller;

use App\Api\Sudo\Input\Org\GetOrgsInput;
use App\Api\Sudo\Object\OrgObject;
use App\Api\Sudo\Object\ProjectObject;
use App\Entity\Project;
use App\Service\Organization\OrganizationService;
use App\Service\Project\ProjectService;
use App\Service\SendPause\SendPauseService;
use App\Service\Sudo\SudoPermission;
use Hyvor\Internal\Auth\AuthInterface;
use Hyvor\Internal\Bundle\Api\SudoPermissionRequired;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[SudoPermissionRequired(SudoPermission::ACCESS_SUDO)]
class OrgController extends AbstractController
{
    public function __construct(
        private OrganizationService $organizationService,
        private ProjectService $projectService,
        private SendPauseService $sendPauseService,
        private AuthInterface $auth,
    ) {}

    #[Route('/orgs', methods: 'GET')]
    public function getOrgs(#[MapQueryString] GetOrgsInput $input): JsonResponse
    {
        $orgIds = $this->organizationService->getOrganizationIds(
            $input->limit,
            $input->before_id,
            $input->send_paused,
        );

        // the id-descending order is preserved so that the client can use
        // the last id as the cursor for the next page
        return $this->json($this->createOrgObjects($orgIds));
    }

    #[Route('/orgs/{id}', requirements: ['id' => Requirement::DIGITS], methods: 'GET')]
    public function getOrg(int $id): JsonResponse
    {
        return $this->json([
            'org' => $this->createOrgObjects([$id])[0],
            'projects' => array_map(
                fn(Project $project) => new ProjectObject($project),
                $this->projectService->getProjectsByOrganizationId($id),
            ),
        ]);
    }

    #[Route('/orgs/{id}/pause-sending', requirements: ['id' => Requirement::DIGITS], methods: 'POST')]
    public function pauseSending(int $id): JsonResponse
    {
        $this->sendPauseService->pauseOrganization($id);
        return $this->json($this->createOrgObjects([$id])[0]);
    }

    #[Route('/orgs/{id}/resume-sending', requirements: ['id' => Requirement::DIGITS], methods: 'POST')]
    public function resumeSending(int $id): JsonResponse
    {
        $this->sendPauseService->resumeOrganization($id);
        return $this->json($this->createOrgObjects([$id])[0]);
    }

    /**
     * Batch-resolves organization details, project counts, and send pauses (no N+1 lookups)
     *
     * @param int[] $orgIds
     * @return OrgObject[]
     */
    private function createOrgObjects(array $orgIds): array
    {
        if ($orgIds === []) {
            return [];
        }

        $organizations = $this->auth->organizations($orgIds, includeBillingInfo: true);
        $projectCounts = $this->organizationService->getProjectCounts($orgIds);
        $pauses = $this->sendPauseService->getOrganizationPauses($orgIds);

        return array_map(
            fn(int $orgId) => new OrgObject(
                $orgId,
                $organizations[$orgId] ?? null,
                $projectCounts[$orgId] ?? 0,
                $pauses[$orgId] ?? null,
            ),
            $orgIds,
        );
    }
}
