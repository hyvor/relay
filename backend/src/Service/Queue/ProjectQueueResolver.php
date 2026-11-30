<?php

namespace App\Service\Queue;

use App\Entity\Project;
use App\Entity\Queue;
use App\Entity\Type\QueueType;
use App\Service\Project\ProjectService;
use App\Service\Queue\Event\ProjectQueueSelectingEvent;
use App\Service\Queue\Exception\NoQueuesFoundException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

class ProjectQueueResolver
{

    public function __construct(
        private EntityManagerInterface $em,
        private EventDispatcherInterface $ed,
        private QueueService $queueService,
        private ProjectService $projectService,
    ) {}

    /**
     * @throws NoQueuesFoundException
     */
    public function resolve(Project $project): Queue
    {
        return $project->getQueue() ?? $this->assign($project);
    }

    /**
     * @throws NoQueuesFoundException
     */
    private function assign(Project $project, bool $flush = true): Queue
    {
        $event = new ProjectQueueSelectingEvent($project);
        $this->ed->dispatch($event);

        $queue = $event->getQueue() ?? $this->queueService->selectQueue(
            QueueType::fromProjectSendType($project->getSendType()),
            $project->getId(),
        );

        if ($event->isCacheable()) {
            $project->setQueue($queue);

            if ($flush) {
                $this->em->flush();
            }
        }

        return $queue;
    }

    /**
     * @throws NoQueuesFoundException
     */
    public function reassignProjectsOfOrganization(int $organizationId): void
    {
        $projects = $this->projectService->getProjectsByOrganizationId($organizationId);

        foreach ($projects as $project) {
            if ($project->getQueue()?->getType() === QueueType::DEDICATED) {
                continue;
            }

            $this->assign($project, flush: false);
        }

        $this->em->flush();
    }
}
