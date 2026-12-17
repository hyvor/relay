<?php

namespace App\Tests\Api\Sudo\Org;

use App\Api\Sudo\Controller\OrgController;
use App\Api\Sudo\Object\OrganizationObject;
use App\Api\Sudo\Object\OrgObject;
use App\Service\Organization\OrganizationService;
use App\Tests\Case\WebTestCase;
use App\Tests\Factory\OrganizationSendPauseFactory;
use App\Tests\Factory\ProjectFactory;
use Hyvor\Internal\Auth\AuthFake;
use Hyvor\Internal\Auth\AuthUserOrganization;
use Hyvor\Internal\Auth\Dto\Organization;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(OrgController::class)]
#[CoversClass(OrgObject::class)]
#[CoversClass(OrganizationObject::class)]
#[CoversClass(OrganizationService::class)]
class GetOrgsTest extends WebTestCase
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
            organizationsDatabase: $organizations === [] ? null : $organizations
        );
    }

    public function test_returns_distinct_organizations_referenced_by_projects(): void
    {
        $this->fakeAuth(
            AuthFake::generateOrganization(['id' => 100, 'name' => 'Acme Inc']),
            AuthFake::generateOrganization(['id' => 200, 'name' => 'Globex']),
        );

        ProjectFactory::createOne(['organization_id' => 100]);
        ProjectFactory::createOne(['organization_id' => 100]);
        ProjectFactory::createOne(['organization_id' => 200]);
        $pause = OrganizationSendPauseFactory::createOne(['organization_id' => 200]);

        $response = $this->sudoApi('GET', '/orgs');
        $this->assertSame(200, $response->getStatusCode());

        /** @var array<int, array{id: int, org: array<string, mixed>, projects_count: int, send_paused_at: ?int}> $json */
        $json = $this->getJson();
        $this->assertCount(2, $json);

        $this->assertSame(200, $json[0]['id']);
        $this->assertSame('Globex', $json[0]['org']['name']);
        $this->assertArrayHasKey('billing_email', $json[0]['org']);
        $this->assertArrayHasKey('billing_address', $json[0]['org']);
        $this->assertSame(1, $json[0]['projects_count']);
        $this->assertSame($pause->getCreatedAt()->getTimestamp(), $json[0]['send_paused_at']);

        $this->assertSame(100, $json[1]['id']);
        $this->assertSame('Acme Inc', $json[1]['org']['name']);
        $this->assertSame(2, $json[1]['projects_count']);
        $this->assertNull($json[1]['send_paused_at']);
    }

    public function test_includes_paused_organizations_without_projects(): void
    {
        $this->fakeAuth(
            AuthFake::generateOrganization(['id' => 100, 'name' => 'Acme Inc']),
        );

        ProjectFactory::createOne(['organization_id' => 100]);
        OrganizationSendPauseFactory::createOne(['organization_id' => 300]);

        $this->sudoApi('GET', '/orgs');
        $this->assertResponseStatusCodeSame(200);

        /** @var array<int, array{id: int, org: ?array<string, mixed>, projects_count: int}> $json */
        $json = $this->getJson();
        $this->assertSame([300, 100], array_column($json, 'id'));
        $this->assertNull($json[0]['org']); // unknown to auth
        $this->assertSame(0, $json[0]['projects_count']);
    }

    public function test_filters_send_paused(): void
    {
        $this->fakeAuth();

        ProjectFactory::createOne(['organization_id' => 100]);
        ProjectFactory::createOne(['organization_id' => 200]);
        OrganizationSendPauseFactory::createOne(['organization_id' => 100]);

        $this->sudoApi('GET', '/orgs?send_paused=1');
        $this->assertResponseStatusCodeSame(200);

        /** @var array<int, array<string, mixed>> $json */
        $json = $this->getJson();
        $this->assertSame([100], array_column($json, 'id'));
    }

    public function test_limits_results_and_orders_by_id_descending(): void
    {
        $this->fakeAuth();

        ProjectFactory::createOne(['organization_id' => 100]);
        ProjectFactory::createOne(['organization_id' => 200]);
        ProjectFactory::createOne(['organization_id' => 300]);

        $this->sudoApi('GET', '/orgs?limit=2');
        $this->assertResponseStatusCodeSame(200);

        /** @var array<int, array<string, mixed>> $json */
        $json = $this->getJson();
        $this->assertSame([300, 200], array_column($json, 'id'));
    }

    public function test_paginates_with_before_id_cursor(): void
    {
        $this->fakeAuth();

        ProjectFactory::createOne(['organization_id' => 100]);
        ProjectFactory::createOne(['organization_id' => 200]);
        ProjectFactory::createOne(['organization_id' => 300]);

        $this->sudoApi('GET', '/orgs?limit=2&before_id=200');
        $this->assertResponseStatusCodeSame(200);

        /** @var array<int, array<string, mixed>> $json */
        $json = $this->getJson();
        $this->assertSame([100], array_column($json, 'id'));
    }

    public function test_returns_empty_when_no_projects(): void
    {
        $this->fakeAuth();

        $this->sudoApi('GET', '/orgs');
        $this->assertResponseStatusCodeSame(200);
        $this->assertSame([], $this->getJson());
    }

    public function test_fails_when_not_sudo(): void
    {
        $this->fakeAuth();
        $this->sudoApi('GET', '/orgs', createSudoUser: false);
        $this->assertResponseStatusCodeSame(403);
    }
}
