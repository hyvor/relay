<?php

namespace App\Tests\Api\Console\Suppression;

use App\Api\Console\Controller\SuppressionsController;
use App\Entity\Suppression;
use App\Entity\Type\WebhooksEventEnum;
use App\Entity\WebhookDelivery;
use App\Service\Suppression\Event\SuppressionDeletedEvent;
use App\Service\Suppression\SuppressionService;
use App\Tests\Case\WebTestCase;
use App\Tests\Factory\ProjectFactory;
use App\Tests\Factory\SuppressionFactory;
use App\Tests\Factory\WebhookFactory;
use Hyvor\Internal\Bundle\Testing\TestEventDispatcher;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(SuppressionsController::class)]
#[CoversClass(SuppressionService::class)]
#[CoversClass(SuppressionDeletedEvent::class)]
class DeleteSuppressionTest extends WebTestCase
{
    public function test_delete_suppression(): void
    {
        $project = ProjectFactory::createOne();

        $suppression = SuppressionFactory::createOne([
            'project' => $project
        ]);

        $suppressionId = $suppression->getId();

        $response = $this->consoleApi(
            $project,
            'DELETE',
            '/suppressions/' . $suppressionId
        );

        $this->assertSame(200, $response->getStatusCode());

        $suppressionDb = $this->em->getRepository(Suppression::class)->find($suppressionId);
        $this->assertNull($suppressionDb);
        $this->getEd()->assertDispatched(SuppressionDeletedEvent::class);
    }

    public function test_delete_suppression_with_subscribed_webhook(): void
    {
        $project = ProjectFactory::createOne();
        $suppression = SuppressionFactory::createOne(['project' => $project]);
        $suppressionId = $suppression->getId();

        WebhookFactory::createOne([
            'project' => $project,
            'events' => [WebhooksEventEnum::SUPPRESSION_DELETED],
        ]);

        $response = $this->consoleApi($project, 'DELETE', '/suppressions/' . $suppressionId);

        $this->assertSame(200, $response->getStatusCode());

        $deliveries = $this->em->getRepository(WebhookDelivery::class)->findAll();
        $this->assertCount(1, $deliveries);
        $body = json_decode($deliveries[0]->getRequestBody(), true);
        $this->assertIsArray($body);
        $this->assertIsArray($body['payload']);
        $this->assertIsArray($body['payload']['suppression']);
        $this->assertSame($suppressionId, $body['payload']['suppression']['id']);
    }
}
