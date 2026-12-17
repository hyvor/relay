<?php

namespace App\Tests\Api\Sudo\Project;

use App\Api\Sudo\Controller\ProjectController;
use App\Api\Sudo\Object\ProjectObject;
use App\Entity\Project;
use App\Service\SendPause\SendPauseService;
use App\Tests\Case\WebTestCase;
use App\Tests\Factory\ProjectFactory;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(ProjectController::class)]
#[CoversClass(ProjectObject::class)]
#[CoversClass(SendPauseService::class)]
class PauseResumeProjectSendingTest extends WebTestCase
{

    public function test_pauses_sending(): void
    {
        $project = ProjectFactory::createOne();

        $response = $this->sudoApi('POST', '/projects/' . $project->getId() . '/pause-sending');
        $this->assertSame(200, $response->getStatusCode());

        $json = $this->getJson();
        $this->assertIsInt($json['send_paused_at']);

        $project = $this->em->getRepository(Project::class)->find($project->getId());
        $this->assertNotNull($project?->getSendPausedAt());
    }

    public function test_pausing_again_keeps_the_original_pause_time(): void
    {
        $pausedAt = new \DateTimeImmutable('2026-01-01 00:00:00');
        $project = ProjectFactory::createOne(['send_paused_at' => $pausedAt]);

        $this->sudoApi('POST', '/projects/' . $project->getId() . '/pause-sending');
        $this->assertResponseStatusCodeSame(200);
        $this->assertSame($pausedAt->getTimestamp(), $this->getJson()['send_paused_at']);
    }

    public function test_resumes_sending(): void
    {
        $project = ProjectFactory::createOne(['send_paused_at' => new \DateTimeImmutable()]);

        $response = $this->sudoApi('POST', '/projects/' . $project->getId() . '/resume-sending');
        $this->assertSame(200, $response->getStatusCode());
        $this->assertNull($this->getJson()['send_paused_at']);

        $project = $this->em->getRepository(Project::class)->find($project->getId());
        $this->assertNull($project?->getSendPausedAt());
    }

    public function test_pause_returns_404_when_unknown(): void
    {
        $this->sudoApi('POST', '/projects/999999/pause-sending');
        $this->assertResponseStatusCodeSame(404);
    }

    public function test_resume_returns_404_when_unknown(): void
    {
        $this->sudoApi('POST', '/projects/999999/resume-sending');
        $this->assertResponseStatusCodeSame(404);
    }

    public function test_fails_when_not_sudo(): void
    {
        $project = ProjectFactory::createOne();

        $this->sudoApi('POST', '/projects/' . $project->getId() . '/pause-sending', createSudoUser: false);
        $this->assertResponseStatusCodeSame(403);
    }
}
