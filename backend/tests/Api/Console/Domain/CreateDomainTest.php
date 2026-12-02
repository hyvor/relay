<?php

namespace App\Tests\Api\Console\Domain;

use App\Api\Console\Controller\DomainsController;
use App\Api\Console\Object\DomainObject;
use App\Service\App\Validator\DkimPrivateKeyValidator;
use App\Service\Domain\Dkim;
use App\Service\Domain\DomainService;
use App\Service\Cloud\ResourceLimitListener;
use App\Service\Domain\Event\DomainCreatedEvent;
use App\Service\Domain\Event\DomainCreatingEvent;
use Hyvor\Internal\Billing\BillingFake;
use Hyvor\Internal\Billing\License\RelayLicense;
use Hyvor\Internal\Billing\License\Resolved\ResolvedLicense;
use Hyvor\Internal\Billing\License\Resolved\ResolvedLicenseType;
use App\Tests\Case\WebTestCase;
use App\Tests\Factory\DomainFactory;
use App\Tests\Factory\ProjectFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;

#[CoversClass(DomainsController::class)]
#[CoversClass(DomainService::class)]
#[CoversClass(DomainObject::class)]
#[CoversClass(DomainCreatedEvent::class)]
#[CoversClass(DomainCreatingEvent::class)]
#[CoversClass(ResourceLimitListener::class)]
#[CoversClass(DkimPrivateKeyValidator::class)]
class CreateDomainTest extends WebTestCase
{

    #[TestWith(['not a domain'])]
    #[TestWith(['localhost'])]
    #[TestWith(['-bad.example.com'])]
    #[TestWith(['exa_mple.com'])]
    public function test_fails_when_domain_name_is_invalid(string $domain): void
    {
        $project = ProjectFactory::createOne();

        $this->consoleApi($project, 'POST', '/domains', ['domain' => $domain]);

        $this->assertResponseStatusCodeSame(422);
    }

    public function test_fails_when_domain_already_exists(): void
    {
        $project = ProjectFactory::createOne();
        $domain = DomainFactory::createOne([
            'project' => $project,
            'domain' => 'example.com',
        ]);


        $this->consoleApi(
            $project,
            'POST',
            '/domains',
            [
                'domain' => 'example.com',
            ],
        );


        $this->assertResponseStatusCodeSame(400);
        $json = $this->getJson();
        $this->assertSame('Domain already exists', $json['message']);

        $this->getEd()->assertNotDispatched(DomainCreatedEvent::class);
    }

    public function test_creates_domain(): void
    {
        $project = ProjectFactory::createOne();

        $this->consoleApi(
            $project,
            'POST',
            '/domains',
            [
                'domain' => 'example.com',
            ],
        );

        $this->assertResponseStatusCodeSame(200);

        $json = $this->getJson();

        $this->assertSame('example.com', $json['domain']);
        $dkimSelector = $json['dkim_selector'];
        $this->assertIsString($dkimSelector);

        $this->assertStringStartsWith('rly', $dkimSelector);
        $this->assertSame($dkimSelector . '._domainkey.example.com', $json['dkim_host']);

        $dkimTxtValue = $json['dkim_txt_value'];
        $this->assertIsString($dkimTxtValue);
        $this->assertStringStartsWith('v=DKIM1; k=rsa; p=', $dkimTxtValue);

        $this->getEd()->assertDispatched(DomainCreatedEvent::class);
        $firstEvent = $this->getEd()->getFirstEvent(DomainCreatedEvent::class);
        $this->assertSame(
            $json['id'],
            $firstEvent->domain->getId()
        );
    }

    public function test_creates_domain_with_custom_selector(): void
    {
        $project = ProjectFactory::createOne();

        $this->consoleApi(
            $project,
            'POST',
            '/domains',
            [
                'domain' => 'example.com',
                'dkim_selector' => 'mysel',
            ],
        );

        $this->assertResponseStatusCodeSame(200);

        $json = $this->getJson();
        $this->assertSame('example.com', $json['domain']);
        $this->assertSame('mysel', $json['dkim_selector']);
        $this->assertSame('mysel._domainkey.example.com', $json['dkim_host']);
    }

    public function test_creates_domain_with_custom_private_key(): void
    {
        $project = ProjectFactory::createOne();

        ['private' => $privateKey, 'public' => $publicKey] = Dkim::generateDkimKeys();

        $this->consoleApi(
            $project,
            'POST',
            '/domains',
            [
                'domain' => 'example.com',
                'dkim_private_key' => $privateKey,
            ],
        );

        $this->assertResponseStatusCodeSame(200);

        $json = $this->getJson();
        $this->assertSame('example.com', $json['domain']);
        $this->assertSame($publicKey, $json['dkim_public_key']);
        $this->assertIsString($json['dkim_txt_value']);
        $this->assertStringStartsWith('v=DKIM1; k=rsa; p=', $json['dkim_txt_value']);
    }

    public function test_fails_with_invalid_selector(): void
    {
        $project = ProjectFactory::createOne();

        $this->consoleApi(
            $project,
            'POST',
            '/domains',
            [
                'domain' => 'example.com',
                'dkim_selector' => 'invalid selector!',
            ],
        );

        $this->assertResponseFailed(422, 'DKIM selector must be a valid DNS label');
    }

    #[TestWith(['invalid private key!'])]
    public function test_fails_with_invalid_private_key(mixed $key): void
    {
        $project = ProjectFactory::createOne();

        $this->consoleApi(
            $project,
            'POST',
            '/domains',
            [
                'domain' => 'example.com',
                'dkim_private_key' => $key,
            ],
        );

        $this->assertResponseFailed(422, 'The provided DKIM private key is invalid or poorly formatted');
    }

    public function test_checks_private_key_bits(): void
    {

        $project = ProjectFactory::createOne();

        ['private' => $privateKey] = Dkim::generateDkimKeys(bits: 512);

        $this->consoleApi(
            $project,
            'POST',
            '/domains',
            [
                'domain' => 'example.com',
                'dkim_private_key' => $privateKey,
            ],
        );

        $this->assertResponseFailed(422, 'The private key is too weak (512 bits)');

    }


    private function setDomainLimit(int $limit): void
    {
        /** @var BillingFake $billing */
        $billing = $this->container->get(BillingFake::class);
        $billing->setLicenses([
            1 => new ResolvedLicense(
                ResolvedLicenseType::SUBSCRIPTION,
                RelayLicense::fromArray(['domains' => $limit])
            ),
        ]);
    }

    public function test_cloud_fails_when_domain_limit_reached(): void
    {
        $this->setEnvVar('DEPLOYMENT', 'cloud');
        $this->setDomainLimit(1);

        // domains of other projects of the same organization count
        DomainFactory::createOne(['project' => ProjectFactory::createOne(['organization_id' => 1])]);
        $project = ProjectFactory::createOne(['organization_id' => 1]);

        $this->consoleApi($project, 'POST', '/domains', ['domain' => 'example.com']);

        $this->assertResponseStatusCodeSame(422);
        $message = $this->getJson()['message'];
        $this->assertIsString($message);
        $this->assertStringContainsString('maximum number of domains (1)', $message);

        $this->getEd()->assertDispatched(DomainCreatingEvent::class);
        $this->getEd()->assertNotDispatched(DomainCreatedEvent::class);
        $this->assertSame(1, DomainFactory::count());
    }
}
