<?php

namespace App\Service\Cloud\Comms;

use App\Service\Project\ProjectService;
use App\Service\ProjectUser\ProjectUserService;
use Hyvor\Internal\Bundle\Comms\Event\FromCore\Resource\GetResources;
use Hyvor\Internal\Bundle\Comms\Event\FromCore\Resource\GetResourcesResponse;
use Hyvor\Internal\Bundle\Comms\Event\FromCore\Resource\OrganizationResource;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener]
class GetResourcesListener
{
    public function __construct(
        private ProjectService $projectService,
        private ProjectUserService $projectUserService,
    ) {
    }

    public function __invoke(GetResources $event): void
    {
        $userId = $event->getUserId();

        if ($userId === null) {
            $resources = array_map(
                fn($project) => new OrganizationResource($project->getId(), $project->getName()),
                $this->projectService->getProjectsByOrganizationId($event->getOrganizationId()),
            );
        } else {
            $projectUsers = $this->projectUserService->getProjectsOfUserInOrg($userId, $event->getOrganizationId());
            usort($projectUsers, fn($a, $b) => $a->getProject()->getId() <=> $b->getProject()->getId());

            $resources = array_map(
                fn($projectUser) => new OrganizationResource(
                    $projectUser->getProject()->getId(),
                    $projectUser->getProject()->getName(),
                    $projectUser->getScopes(),
                ),
                $projectUsers,
            );
        }

        $event->setResponse(new GetResourcesResponse($resources));
    }
}
