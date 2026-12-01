<?php

namespace App\Tests\Api\Console\Org;

use App\Api\Console\Controller\Org\ProjectsController;
use App\Api\Console\Object\ProjectObject;
use App\Entity\Project;
use App\Entity\Type\ProjectSendType;
use App\Service\Cloud\ResourceLimitListener;
use App\Service\Project\Event\ProjectCreatingEvent;
use App\Tests\Factory\ProjectFactory;
use Hyvor\Internal\Billing\BillingFake;
use Hyvor\Internal\Billing\License\RelayLicense;
use Hyvor\Internal\Billing\License\Resolved\ResolvedLicense;
use Hyvor\Internal\Billing\License\Resolved\ResolvedLicenseType;
use App\Service\Project\ProjectService;
use App\Tests\Case\WebTestCase;
use Hyvor\Internal\Auth\AuthFake;
use Hyvor\Internal\Auth\AuthUserOrganization;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\BrowserKit\Cookie;

#[CoversClass(ProjectsController::class)]
#[CoversClass(ProjectService::class)]
#[CoversClass(ProjectObject::class)]
#[CoversClass(ProjectCreatingEvent::class)]
#[CoversClass(ResourceLimitListener::class)]
class CreateProjectTest extends WebTestCase
{
    protected function shouldEnableAuthFake(): bool
    {
        return false;
    }

    public function test_create_project_valid(): void
    {
        AuthFake::enableForSymfony(
            $this->container,
            ['id' => 1],
            new AuthUserOrganization(
                id: 1,
                name: 'Fake Organization',
                role: 'member',
            ),
        );

        $this->client->getCookieJar()->set(new Cookie('authsess', 'validSession'));

        $this->client->request(
            "POST",
            "/api/console/projects",
            [
                'name' => 'Valid Project Name',
                'send_type' => 'transactional',
            ],
            server: [
                'HTTP_X_ORGANIZATION_ID' => '1',
            ],
        );

        $this->assertResponseStatusCodeSame(200);

        $json = $this->getJson();
        $this->assertArrayHasKey('project', $json);
        $this->assertArrayHasKey('project_user', $json);

        $jsonProjectUser = $json['project_user'];
        $this->assertIsArray($jsonProjectUser);
        $this->assertArrayHasKey('scopes', $jsonProjectUser);
        $project = $jsonProjectUser['project'];
        $scopes = $jsonProjectUser['scopes'];

        $this->assertIsArray($project);
        $this->assertIsArray($scopes);

        $this->assertArrayHasKey('id', $project);
        $this->assertArrayHasKey('created_at', $project);
        $this->assertArrayHasKey('name', $project);
        $this->assertSame(14, count($scopes));

        $projectDb = $this->em->getRepository(Project::class)->find($project['id']);
        $this->assertNotNull($projectDb);
        $this->assertSame('Valid Project Name', $projectDb->getName());
        $this->assertSame(ProjectSendType::TRANSACTIONAL, $projectDb->getSendType());
        $this->assertSame('session:', $projectDb->getCreatedBySource());
    }

    private function setProjectLimit(int $limit): void
    {
        /** @var BillingFake $billing */
        $billing = $this->container->get(BillingFake::class);
        $billing->setLicenses([
            1 => new ResolvedLicense(
                ResolvedLicenseType::SUBSCRIPTION,
                RelayLicense::fromArray(['projects' => $limit])
            ),
        ]);
    }

    private function createProjectRequest(): void
    {
        AuthFake::enableForSymfony(
            $this->container,
            ['id' => 1],
            new AuthUserOrganization(id: 1, name: 'Fake Organization', role: 'member'),
        );

        $this->client->getCookieJar()->set(new Cookie('authsess', 'validSession'));
        $this->client->request(
            'POST',
            '/api/console/projects',
            ['name' => 'New Project', 'send_type' => 'transactional'],
            server: ['HTTP_X_ORGANIZATION_ID' => '1'],
        );
    }

    public function test_cloud_fails_when_project_limit_reached(): void
    {
        $this->setEnvVar('DEPLOYMENT', 'cloud');
        $this->setProjectLimit(1);
        ProjectFactory::createOne(['organization_id' => 1]);

        $this->createProjectRequest();

        $this->assertResponseStatusCodeSame(422);
        $message = $this->getJson()['message'];
        $this->assertIsString($message);
        $this->assertStringContainsString('maximum number of projects (1)', $message);
        $this->assertSame(1, ProjectFactory::count());
        $this->getEd()->assertDispatched(ProjectCreatingEvent::class);
    }
}
