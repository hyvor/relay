<?php

namespace App\Tests\Api\Sudo\Org;

use App\Api\Sudo\Controller\OrgController;
use App\Api\Sudo\Object\OrgObject;
use App\Tests\Case\WebTestCase;
use App\Tests\Factory\OrganizationSendPauseFactory;
use App\Tests\Factory\ProjectFactory;
use Hyvor\Internal\Auth\AuthFake;
use Hyvor\Internal\Auth\AuthUserOrganization;
use Hyvor\Internal\Auth\Dto\Organization;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(OrgController::class)]
#[CoversClass(OrgObject::class)]
class GetOrgTest extends WebTestCase
{
    protected function shouldEnableAuthFake(): bool
    {
        return false;
    }

    private function fakeAuth(Organization ...$organizations): void
    {
        AuthFake::enableForSymfony(
            $this->container,
            ['id' => 1],
            new AuthUserOrganization(id: 1, name: 'Fake Organization', role: 'admin'),
            organizationsDatabase: $organizations === [] ? null : $organizations,
        );
    }

    public function test_returns_org_with_projects(): void
    {
        $this->fakeAuth(
            AuthFake::generateOrganization(['id' => 42, 'name' => 'Acme Inc']),
        );

        $project1 = ProjectFactory::createOne(['organization_id' => 42]);
        $project2 = ProjectFactory::createOne([
            'organization_id' => 42,
            'send_paused_at' => new \DateTimeImmutable(),
        ]);
        ProjectFactory::createOne(['organization_id' => 43]);
        $pause = OrganizationSendPauseFactory::createOne(['organization_id' => 42]);

        $this->sudoApi('GET', '/orgs/42');
        $this->assertResponseStatusCodeSame(200);

        /** @var array{org: array<string, mixed>, projects: array<int, array<string, mixed>>} $json */
        $json = $this->getJson();

        $this->assertSame(42, $json['org']['id']);
        $this->assertIsArray($json['org']['org']);
        $this->assertSame('Acme Inc', $json['org']['org']['name']);
        $this->assertSame(2, $json['org']['projects_count']);
        $this->assertSame($pause->getCreatedAt()->getTimestamp(), $json['org']['send_paused_at']);

        $this->assertSame([$project1->getId(), $project2->getId()], array_column($json['projects'], 'id'));
        $this->assertNull($json['projects'][0]['send_paused_at']);
        $this->assertIsInt($json['projects'][1]['send_paused_at']);
    }

    public function test_returns_unknown_org(): void
    {
        // the organizations database only knows org 1
        $this->fakeAuth(
            AuthFake::generateOrganization(['id' => 1, 'name' => 'Other Org']),
        );

        $this->sudoApi('GET', '/orgs/999');
        $this->assertResponseStatusCodeSame(200);

        /** @var array{org: array<string, mixed>, projects: array<int, mixed>} $json */
        $json = $this->getJson();
        $this->assertSame(999, $json['org']['id']);
        $this->assertNull($json['org']['org']);
        $this->assertSame(0, $json['org']['projects_count']);
        $this->assertNull($json['org']['send_paused_at']);
        $this->assertSame([], $json['projects']);
    }

    public function test_fails_when_not_sudo(): void
    {
        $this->fakeAuth();
        $this->sudoApi('GET', '/orgs/1', createSudoUser: false);
        $this->assertResponseStatusCodeSame(403);
    }
}
