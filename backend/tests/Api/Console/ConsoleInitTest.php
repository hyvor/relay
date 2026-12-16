<?php

namespace App\Tests\Api\Console;

use App\Api\Console\Controller\ConsoleController;
use App\Api\Console\Object\ProjectObject;
use App\Service\Project\ProjectService;
use App\Service\ProjectUser\ProjectUserService;
use App\Service\Send\Compliance;
use App\Tests\Case\WebTestCase;
use App\Tests\Factory\InstanceFactory;
use App\Tests\Factory\ProjectFactory;
use App\Tests\Factory\ProjectUserFactory;
use Hyvor\Internal\Auth\AuthFake;
use Hyvor\Internal\Auth\AuthUserOrganization;
use Hyvor\Internal\Sudo\SudoUserFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\BrowserKit\Cookie;

#[CoversClass(ConsoleController::class)]
#[CoversClass(ProjectService::class)]
#[CoversClass(ProjectUserService::class)]
#[CoversClass(ProjectObject::class)]
#[CoversClass(Compliance::class)]
class ConsoleInitTest extends WebTestCase
{
    protected function shouldEnableAuthFake(): bool
    {
        return false;
    }

    public function test_init_console(): void
    {
        AuthFake::enableForSymfony(
            $this->container,
            ['id' => 1],
            new AuthUserOrganization(
                id: 1,
                name: 'Fake Organization',
                role: 'admin'
            )
        );

        $this->client->getCookieJar()->set(new Cookie('authsess', 'validSession'));
        SudoUserFactory::createOne(['user_id' => 1]);

        ProjectUserFactory::createMany(5, [
            'user_id' => 1,
            'project' => ProjectFactory::new([
                'organization_id' => 1
            ])
        ]);

        ProjectUserFactory::createMany(2, [
            'user_id' => 2,
            'project' => ProjectFactory::new([
                'organization_id' => 1
            ])
        ]);

        ProjectUserFactory::createMany(2, [
            'user_id' => 1,
            'project' => ProjectFactory::new([
                'organization_id' => 2
            ])
        ]);

        $this->client->request(
            "GET",
            "/api/console/init",
        );

        $this->assertResponseStatusCodeSame(200);

        $json = $this->getJson();
        $this->assertArrayHasKey('project_users', $json);
        $this->assertArrayHasKey('config', $json);
        $this->assertIsArray($json['project_users']);
        $this->assertCount(5, $json['project_users']); // system project not selected, because it has org ID 0
        $this->assertIsArray($json['config']);
        $this->assertIsArray($json['config']['user']);
        $this->assertTrue($json['config']['user']['is_sudo']);
        $this->assertIsArray($json['config']['app']);
        $this->assertFalse($json['config']['app']['send_restricted']);

        $this->assertIsArray($json['config']['app']['api_keys']);
        $apiKeyScopes = $json['config']['app']['api_keys']['scopes'];
        $this->assertIsArray($apiKeyScopes);
        $this->assertContains('sends.send', $apiKeyScopes);
        $this->assertNotContains('org.projects.create', $apiKeyScopes);
    }

    public function test_init_console_send_restricted_in_cloud(): void
    {
        $_ENV['DEPLOYMENT'] = 'cloud';
        AuthFake::enableForSymfony(
            $this->container,
            ['id' => 1],
            new AuthUserOrganization(id: 1, name: 'Fake Organization', role: 'admin')
        );
        $this->client->getCookieJar()->set(new Cookie('authsess', 'validSession'));
        InstanceFactory::createOne();

        $this->client->request("GET", "/api/console/init");

        $this->assertResponseStatusCodeSame(200);

        $json = $this->getJson();
        $this->assertIsArray($json['config']);
        $this->assertIsArray($json['config']['app']);
        $this->assertTrue($json['config']['app']['send_restricted']);
    }

    public function test_init_console_without_org(): void
    {
        AuthFake::enableForSymfony($this->container, ['id' => 1]);

        $this->client->getCookieJar()->set(new Cookie('authsess', 'validSession'));
        SudoUserFactory::createOne(['user_id' => 1]);

        $this->client->request(
            "GET",
            "/api/console/init",
        );

        $this->assertResponseStatusCodeSame(200);

        $json = $this->getJson();
        $this->assertArrayHasKey('project_users', $json);
        $this->assertArrayHasKey('config', $json);
        $this->assertIsArray($json['project_users']);
        $this->assertCount(0, $json['project_users']);
        $this->assertIsArray($json['config']);
        $this->assertIsArray($json['config']['user']);
        $this->assertTrue($json['config']['user']['is_sudo']);
    }

    public function test_init_console_non_sudo_user(): void
    {
        AuthFake::enableForSymfony($this->container, ['id' => 1]);

        $this->client->getCookieJar()->set(new Cookie('authsess', 'validSession'));

        $this->client->request(
            "GET",
            "/api/console/init",
        );

        $this->assertResponseStatusCodeSame(200);

        $json = $this->getJson();
        $this->assertIsArray($json['config']);
        $this->assertIsArray($json['config']['user']);
        $this->assertFalse($json['config']['user']['is_sudo']);
    }
}
