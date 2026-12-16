<?php

namespace App\Tests\Service\Cloud\Comms;

use App\Service\Cloud\Comms\GetResourcesListener;
use App\Tests\Case\WebTestCase;
use App\Tests\Factory\ProjectFactory;
use App\Tests\Factory\ProjectUserFactory;
use Hyvor\Internal\Bundle\Comms\Event\FromCore\Resource\GetResources;
use Hyvor\Internal\Bundle\Comms\Event\FromCore\Resource\GetResourcesResponse;
use Hyvor\Internal\Bundle\Comms\Event\FromCore\Resource\OrganizationResource;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(GetResourcesListener::class)]
class GetResourcesListenerTest extends WebTestCase
{

    /**
     * @return OrganizationResource[]
     */
    private function dispatch(GetResources $event): array
    {
        $this->getEd()->dispatch($event);

        $response = $event->getResponse();
        $this->assertInstanceOf(GetResourcesResponse::class, $response);

        return $response->getResources();
    }

    public function test_all_projects_of_organization(): void
    {
        $first = ProjectFactory::createOne(['organization_id' => 1, 'name' => 'First']);
        $second = ProjectFactory::createOne(['organization_id' => 1, 'name' => 'Second']);
        ProjectFactory::createOne(['organization_id' => 2]);

        $resources = $this->dispatch(new GetResources(organizationId: 1));

        $this->assertCount(2, $resources);
        $this->assertSame($first->getId(), $resources[0]->getId());
        $this->assertSame('First', $resources[0]->getName());
        $this->assertNull($resources[0]->getScopes());
        $this->assertSame($second->getId(), $resources[1]->getId());
        $this->assertSame('Second', $resources[1]->getName());
    }

    public function test_projects_of_user_with_scopes(): void
    {
        $userId = 12345;

        $readOnly = ProjectFactory::createOne(['organization_id' => 1, 'name' => 'Read only']);
        $readWrite = ProjectFactory::createOne(['organization_id' => 1, 'name' => 'Read write']);
        $notAdded = ProjectFactory::createOne(['organization_id' => 1]);
        $otherOrg = ProjectFactory::createOne(['organization_id' => 2]);

        ProjectUserFactory::createOne(['project' => $readWrite, 'user_id' => $userId, 'scopes' => ['project.read', 'project.write']]);
        ProjectUserFactory::createOne(['project' => $readOnly, 'user_id' => $userId, 'scopes' => ['project.read']]);
        ProjectUserFactory::createOne(['project' => $notAdded, 'user_id' => 999]);
        ProjectUserFactory::createOne(['project' => $otherOrg, 'user_id' => $userId]);

        $resources = $this->dispatch(new GetResources(organizationId: 1, userId: $userId));

        // ordered by project id
        $this->assertCount(2, $resources);
        $this->assertSame($readOnly->getId(), $resources[0]->getId());
        $this->assertSame('Read only', $resources[0]->getName());
        $this->assertSame(['project.read'], $resources[0]->getScopes());
        $this->assertSame($readWrite->getId(), $resources[1]->getId());
        $this->assertSame(['project.read', 'project.write'], $resources[1]->getScopes());
    }

    public function test_no_projects(): void
    {
        $this->assertSame([], $this->dispatch(new GetResources(organizationId: 1)));
        $this->assertSame([], $this->dispatch(new GetResources(organizationId: 1, userId: 12345)));
    }

}
