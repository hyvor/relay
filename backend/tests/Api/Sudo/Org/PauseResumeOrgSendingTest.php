<?php

namespace App\Tests\Api\Sudo\Org;

use App\Api\Sudo\Controller\OrgController;
use App\Entity\OrganizationSendPause;
use App\Service\SendPause\SendPauseService;
use App\Tests\Case\WebTestCase;
use App\Tests\Factory\OrganizationSendPauseFactory;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(OrgController::class)]
#[CoversClass(SendPauseService::class)]
class PauseResumeOrgSendingTest extends WebTestCase
{

    public function test_pauses_sending(): void
    {
        $this->sudoApi('POST', '/orgs/42/pause-sending');
        $this->assertResponseStatusCodeSame(200);

        $json = $this->getJson();
        $this->assertSame(42, $json['id']);
        $this->assertIsInt($json['send_paused_at']);

        $pause = $this->em->getRepository(OrganizationSendPause::class)->find(42);
        $this->assertNotNull($pause);
    }

    public function test_pausing_again_keeps_the_original_pause(): void
    {
        $pausedAt = new \DateTimeImmutable('2026-01-01 00:00:00');
        OrganizationSendPauseFactory::createOne(['organization_id' => 42, 'created_at' => $pausedAt]);

        $this->sudoApi('POST', '/orgs/42/pause-sending');
        $this->assertResponseStatusCodeSame(200);
        $this->assertSame($pausedAt->getTimestamp(), $this->getJson()['send_paused_at']);

        $this->assertCount(1, $this->em->getRepository(OrganizationSendPause::class)->findAll());
    }

    public function test_resumes_sending(): void
    {
        OrganizationSendPauseFactory::createOne(['organization_id' => 42]);
        OrganizationSendPauseFactory::createOne(['organization_id' => 43]);

        $this->sudoApi('POST', '/orgs/42/resume-sending');
        $this->assertResponseStatusCodeSame(200);
        $this->assertNull($this->getJson()['send_paused_at']);

        $this->em->clear();
        $this->assertNull($this->em->getRepository(OrganizationSendPause::class)->find(42));
        $this->assertNotNull($this->em->getRepository(OrganizationSendPause::class)->find(43));
    }

    public function test_fails_when_not_sudo(): void
    {
        $this->sudoApi('POST', '/orgs/42/pause-sending', createSudoUser: false);
        $this->assertResponseStatusCodeSame(403);
    }
}
