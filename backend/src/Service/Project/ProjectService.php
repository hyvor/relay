<?php

namespace App\Service\Project;

use Hyvor\Internal\CloudApi\Scope\RelayScope;
use App\Entity\Project;
use App\Entity\ProjectUser;
use App\Entity\Type\ProjectSendType;
use App\Service\Project\Dto\UpdateProjectDto;
use App\Service\Project\Event\ProjectCreatingEvent;
use App\Service\Project\Exception\ProjectCreationNotAllowedException;
use App\Service\ProjectUser\ProjectUserService;
use Doctrine\ORM\EntityManagerInterface;
use Hyvor\Internal\Bundle\Comms\CommsInterface;
use Hyvor\Internal\Bundle\Comms\Event\ToCore\Resource\ResourceCreated;
use Hyvor\Internal\Component\Component;
use Hyvor\Internal\Deployment;
use Hyvor\Internal\InternalConfig;
use Symfony\Component\Clock\ClockAwareTrait;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

class ProjectService
{

    use ClockAwareTrait;

    public function __construct(
        private EntityManagerInterface $em,
        private EventDispatcherInterface $ed,
        private ProjectUserService $projectUserService,
        private CommsInterface $comms,
        private InternalConfig $internalConfig,
    ) {}

    public function getTotalProjectsCount(): int
    {
        return $this->em->getRepository(Project::class)->count();
    }

    public function getProjectById(int $id): ?Project
    {
        return $this->em->getRepository(Project::class)->find($id);
    }

    /**
     * Distinct, non-null organization ids referenced by projects, ordered by
     * id descending. Paginated via a cursor ($beforeId) since there could be
     * thousands of distinct organizations.
     *
     * @return int[]
     */
    public function getDistinctOrganizationIds(int $limit, ?int $beforeId = null): array
    {
        $qb = $this->em
            ->getRepository(Project::class)->createQueryBuilder('p')
            ->select('DISTINCT p.organization_id AS organization_id')
            ->where('p.organization_id IS NOT NULL')
            ->orderBy('p.organization_id', 'DESC')
            ->setMaxResults($limit);

        if ($beforeId !== null) {
            $qb
                ->andWhere('p.organization_id < :beforeId')
                ->setParameter('beforeId', $beforeId);
        }

        /** @var array<int, array{organization_id: int}> $rows */
        $rows = $qb->getQuery()->getScalarResult();

        return array_map(fn(array $row) => (int)$row['organization_id'], $rows);
    }

    /**
     * @return Project[]
     */
    public function getProjectsByOrganizationId(int $organizationId): array
    {
        return $this->em->getRepository(Project::class)->findBy(
            ['organization_id' => $organizationId],
            ['id' => 'ASC'],
        );
    }

    /**
     * @return Project[]
     */
    public function getProjects(
        int $limit,
        ?int $beforeId = null,
        ?string $search = null,
        ?int $organizationId = null,
    ): array {
        $qb = $this->em
            ->getRepository(Project::class)->createQueryBuilder('p')
            ->leftJoin('p.queue', 'q')
            ->addSelect('q')
            ->orderBy('p.id', 'DESC')
            ->setMaxResults($limit);

        if ($beforeId !== null) {
            $qb
                ->andWhere('p.id < :beforeId')
                ->setParameter('beforeId', $beforeId);
        }

        if ($search !== null) {
            $qb
                ->andWhere('LOWER(p.name) LIKE LOWER(:search)')
                ->setParameter('search', '%' . $search . '%');
        }

        if ($organizationId !== null) {
            $qb
                ->andWhere('p.organization_id = :orgId')
                ->setParameter('orgId', $organizationId);
        }

        /** @var Project[] */
        return $qb->getQuery()->getResult();
    }

    /**
     * @return array{
     *     project: Project,
     *     projectUser: ($userId is null ? null : ProjectUser)
     * }
     * @throws ProjectCreationNotAllowedException
     */
    public function createProject(
        int $organizationId,
        string $name,
        ProjectSendType $sendType,
        ?int $userId = null,
        bool $isSystemProject = false,
        ?string $createdBySource = null,
    ): array {
        $creatingEvent = new ProjectCreatingEvent($userId, $organizationId, $isSystemProject);
        $this->ed->dispatch($creatingEvent);

        if ($creatingEvent->error !== null) {
            throw new ProjectCreationNotAllowedException($creatingEvent->error);
        }

        return $this->em->wrapInTransaction(function () use (
            $organizationId,
            $name,
            $sendType,
            $userId,
            $isSystemProject,
            $createdBySource,
        ) {
            $project = new Project()
                ->setOrganizationId($organizationId)
                ->setName($name)
                ->setCreatedAt($this->now())
                ->setUpdatedAt($this->now())
                ->setSendType($sendType)
                ->setCreatedBySource($createdBySource);

            $this->em->persist($project);

            $projectUser = null;
            if ($userId) {
                $projectUser = $this->projectUserService->createProjectUser(
                    $project,
                    $userId,
                    RelayScope::all(),
                    flush: false,
                );
            }

            if ($this->internalConfig->getDeployment() === Deployment::CLOUD && !$isSystemProject) {
                $this->comms->send(
                    new ResourceCreated(
                        Component::RELAY,
                        $organizationId,
                    ),
                );
            }

            return [
                'project' => $project,
                'projectUser' => $projectUser,
            ];
        });
    }

    public function updateProject(Project $project, UpdateProjectDto $updates): Project
    {
        if ($updates->hasProperty('name')) {
            $project->setName($updates->name);
        }

        $project->setUpdatedAt(new \DateTimeImmutable());

        $this->em->flush();

        return $project;
    }
}
