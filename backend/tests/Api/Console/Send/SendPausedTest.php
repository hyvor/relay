<?php

namespace App\Tests\Api\Console\Send;

use App\Api\Console\Controller\SendsController;
use App\Entity\Send;
use App\Entity\Type\DomainStatus;
use App\Entity\Type\SendRecipientStatus;
use App\Service\SendPause\SendPauseService;
use App\Tests\Case\WebTestCase;
use App\Tests\Factory\DomainFactory;
use App\Tests\Factory\OrganizationSendPauseFactory;
use App\Tests\Factory\ProjectFactory;
use App\Tests\Factory\QueueFactory;
use App\Tests\Factory\SendFactory;
use App\Tests\Factory\SendRecipientFactory;
use Hyvor\Internal\CloudApi\Scope\RelayScope;
use PHPUnit\Framework\Attributes\CoversClass;
use function Zenstruck\Foundry\Persistence\refresh;

#[CoversClass(SendsController::class)]
#[CoversClass(SendPauseService::class)]
class SendPausedTest extends WebTestCase
{

    /**
     * @param array<string, mixed> $projectAttributes
     */
    private function send(array $projectAttributes = []): int
    {
        QueueFactory::createTransactional();
        $project = ProjectFactory::createOne($projectAttributes);

        DomainFactory::createOne([
            'project' => $project,
            'domain' => 'hyvor.com',
            'status' => DomainStatus::ACTIVE,
        ]);

        $this->consoleApi($project, 'POST', '/sends', data: [
            'from' => 'test@hyvor.com',
            'to' => 'test@example.com',
            'body_text' => 'Test email',
        ]);

        return $project->getId();
    }

    public function test_fails_when_project_sending_is_paused(): void
    {
        $projectId = $this->send(['send_paused_at' => new \DateTimeImmutable()]);

        $this->assertResponseStatusCodeSame(400);
        $this->assertSame(
            'Sending is paused for this project. Please contact support.',
            $this->getJson()['message']
        );
        $this->assertCount(0, $this->em->getRepository(Send::class)->findBy(['project' => $projectId]));
    }

    public function test_fails_when_organization_sending_is_paused(): void
    {
        OrganizationSendPauseFactory::createOne(['organization_id' => 55]);

        $projectId = $this->send(['organization_id' => 55]);

        $this->assertResponseStatusCodeSame(400);
        $this->assertSame(
            'Sending is paused for this organization. Please contact support.',
            $this->getJson()['message']
        );
        $this->assertCount(0, $this->em->getRepository(Send::class)->findBy(['project' => $projectId]));
    }

    public function test_sends_when_another_organization_is_paused(): void
    {
        OrganizationSendPauseFactory::createOne(['organization_id' => 56]);

        $projectId = $this->send(['organization_id' => 55]);

        $this->assertResponseStatusCodeSame(200);
        $this->assertCount(1, $this->em->getRepository(Send::class)->findBy(['project' => $projectId]));
    }

    public function test_retry_fails_when_sending_is_paused(): void
    {
        OrganizationSendPauseFactory::createOne(['organization_id' => 55]);

        $project = ProjectFactory::createOne(['organization_id' => 55]);
        $send = SendFactory::createOne([
            'project' => $project,
            'domain' => DomainFactory::createOne(),
            'queue' => QueueFactory::createOne(),
            'queued' => false,
        ]);
        $recipient = SendRecipientFactory::createOne([
            'send' => $send,
            'status' => SendRecipientStatus::FAILED,
        ]);
        refresh($send);

        $this->consoleApi(
            $project,
            'POST',
            '/sends/' . $send->getId() . '/retry',
            scopes: [RelayScope::SENDS_SEND]
        );

        $this->assertResponseStatusCodeSame(400);
        $this->assertSame(
            'Sending is paused for this organization. Please contact support.',
            $this->getJson()['message']
        );

        $this->em->refresh($recipient);
        $this->assertSame(SendRecipientStatus::FAILED, $recipient->getStatus());
    }
}
