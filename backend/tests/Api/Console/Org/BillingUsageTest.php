<?php

namespace App\Tests\Api\Console\Org;

use App\Api\Console\Controller\Org\BillingUsageController;
use App\Service\Cloud\Billing\UsageService;
use App\Tests\Case\WebTestCase;
use App\Tests\Factory\DomainFactory;
use App\Tests\Factory\ProjectFactory;
use Hyvor\Internal\Auth\AuthFake;
use Hyvor\Internal\Auth\AuthUserOrganization;
use Hyvor\Internal\Billing\BillingFake;
use Hyvor\Internal\Billing\License\RelayLicense;
use Hyvor\Internal\Billing\License\Resolved\ResolvedLicense;
use Hyvor\Internal\Billing\License\Resolved\ResolvedLicenseType;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\BrowserKit\Cookie;

#[CoversClass(BillingUsageController::class)]
#[CoversClass(UsageService::class)]
class BillingUsageTest extends WebTestCase
{
    protected function shouldEnableAuthFake(): bool
    {
        return false;
    }

    private function request(): void
    {
        AuthFake::enableForSymfony(
            $this->container,
            ['id' => 1],
            new AuthUserOrganization(id: 1, name: 'Fake Organization', role: 'member'),
        );
        $this->client->getCookieJar()->set(new Cookie('authsess', 'validSession'));
        $this->client->request('GET', '/api/console/billing/usage', server: ['HTTP_X_ORGANIZATION_ID' => '1']);
    }

    public function test_not_available_on_self_hosted(): void
    {
        $this->setEnvVar('DEPLOYMENT', 'on-prem');
        $this->request();
        $this->assertResponseStatusCodeSame(404);
    }

    public function test_returns_usage_and_limits(): void
    {
        $this->setEnvVar('DEPLOYMENT', 'cloud');

        /** @var BillingFake $billing */
        $billing = $this->container->get(BillingFake::class);
        $billing->setLicenses([
            1 => new ResolvedLicense(
                ResolvedLicenseType::SUBSCRIPTION,
                RelayLicense::fromArray(['emails' => 1000, 'projects' => 5, 'domains' => -1])
            ),
        ]);

        $project = ProjectFactory::createOne(['organization_id' => 1]);
        ProjectFactory::createOne(['organization_id' => 2]);
        DomainFactory::createMany(2, ['project' => $project]);
        DomainFactory::createOne(['project' => ProjectFactory::createOne(['organization_id' => 2])]);

        $this->request();
        $this->assertResponseStatusCodeSame(200);

        $json = $this->getJson();
        $this->assertSame(['used' => 0, 'limit' => 1000], $json['emails']);
        $this->assertSame(['used' => 1, 'limit' => 5], $json['projects']);
        $this->assertSame(['used' => 2, 'limit' => -1], $json['domains']);
    }
}
