<?php

namespace App\Tests\Service\Cloud;

use App\Service\Cloud\ResourceLimitListener;
use App\Service\Domain\DomainService;
use App\Service\Domain\Exception\DomainCreationNotAllowedException;
use App\Service\Project\Exception\ProjectCreationNotAllowedException;
use App\Service\Project\ProjectService;
use App\Entity\Type\ProjectSendType;
use App\Tests\Case\KernelTestCase;
use App\Tests\Factory\DomainFactory;
use App\Tests\Factory\ProjectFactory;
use Hyvor\Internal\Billing\BillingFake;
use Hyvor\Internal\Billing\License\RelayLicense;
use Hyvor\Internal\Billing\License\Resolved\ResolvedLicense;
use Hyvor\Internal\Billing\License\Resolved\ResolvedLicenseType;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(ResourceLimitListener::class)]
class ResourceLimitListenerTest extends KernelTestCase
{
    private const int ORG_ID = 1;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setEnvVar('DEPLOYMENT', 'cloud');
    }

    private function setLimits(int $projects, int $domains): void
    {
        /** @var BillingFake $billing */
        $billing = $this->container->get(BillingFake::class);
        $billing->setLicenses([
            self::ORG_ID => new ResolvedLicense(
                ResolvedLicenseType::SUBSCRIPTION,
                RelayLicense::fromArray(['projects' => $projects, 'domains' => $domains])
            ),
        ]);
    }

    private function createProject(int $orgId = self::ORG_ID): void
    {
        /** @var ProjectService $service */
        $service = $this->container->get(ProjectService::class);
        $service->createProject($orgId, 'New', ProjectSendType::TRANSACTIONAL);
    }

    public function test_project_limit_reached(): void
    {
        $this->setLimits(projects: 1, domains: 10);
        ProjectFactory::createOne(['organization_id' => self::ORG_ID]);

        $this->expectException(ProjectCreationNotAllowedException::class);
        $this->expectExceptionMessage('maximum number of projects (1)');
        $this->createProject();
    }

    public function test_project_limit_not_reached(): void
    {
        $this->setLimits(projects: 2, domains: 10);
        ProjectFactory::createOne(['organization_id' => self::ORG_ID]);

        $this->createProject();
        $this->assertSame(2, ProjectFactory::count(['organization_id' => self::ORG_ID]));
    }

    public function test_project_unlimited(): void
    {
        $this->setLimits(projects: -1, domains: -1);
        ProjectFactory::createMany(3, ['organization_id' => self::ORG_ID]);

        $this->createProject();
        $this->assertSame(4, ProjectFactory::count(['organization_id' => self::ORG_ID]));
    }

    public function test_project_limit_not_enforced_on_self_hosted(): void
    {
        $this->setEnvVar('DEPLOYMENT', 'on-prem');
        $this->setLimits(projects: 0, domains: 0);

        $this->createProject();
        $this->assertSame(1, ProjectFactory::count(['organization_id' => self::ORG_ID]));
    }

    public function test_domain_limit_reached_across_projects_of_the_org(): void
    {
        $this->setLimits(projects: 10, domains: 1);
        $other = ProjectFactory::createOne(['organization_id' => self::ORG_ID]);
        DomainFactory::createOne(['project' => $other]);
        $project = ProjectFactory::createOne(['organization_id' => self::ORG_ID]);

        /** @var DomainService $service */
        $service = $this->container->get(DomainService::class);

        $this->expectException(DomainCreationNotAllowedException::class);
        $this->expectExceptionMessage('maximum number of domains (1)');
        $service->createDomain($project, 'example.com');
    }

    public function test_domain_limit_not_reached(): void
    {
        $this->setLimits(projects: 10, domains: 2);
        $project = ProjectFactory::createOne(['organization_id' => self::ORG_ID]);
        DomainFactory::createOne(['project' => $project]);

        /** @var DomainService $service */
        $service = $this->container->get(DomainService::class);
        $domain = $service->createDomain($project, 'example.com');

        $this->assertSame('example.com', $domain->getDomain());
    }
}
