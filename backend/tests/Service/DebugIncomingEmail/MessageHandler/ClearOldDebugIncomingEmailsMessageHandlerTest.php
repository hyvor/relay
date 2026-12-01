<?php

namespace App\Tests\Service\DebugIncomingEmail\MessageHandler;

use App\Entity\DebugIncomingEmail;
use App\Service\DebugIncomingEmail\Message\ClearOldDebugIncomingEmailsMessage;
use App\Service\DebugIncomingEmail\MessageHandler\ClearOldDebugIncomingEmailsMessageHandler;
use App\Tests\Case\KernelTestCase;
use App\Tests\Factory\DebugIncomingEmailFactory;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(ClearOldDebugIncomingEmailsMessageHandler::class)]
class ClearOldDebugIncomingEmailsMessageHandlerTest extends KernelTestCase
{

    public function test_deletes(): void
    {
        DebugIncomingEmailFactory::createOne(['created_at' => new \DateTimeImmutable('-2 years')]);
        DebugIncomingEmailFactory::createOne(['created_at' => new \DateTimeImmutable('-2 months')]);
        DebugIncomingEmailFactory::createOne(['created_at' => new \DateTimeImmutable('-31 days')]);
        $email4 = DebugIncomingEmailFactory::createOne(['created_at' => new \DateTimeImmutable('-1 week')]);
        $email5 = DebugIncomingEmailFactory::createOne(['created_at' => new \DateTimeImmutable('-1 day')]);

        $transport = $this->transport('scheduler_default');
        $transport->send(new ClearOldDebugIncomingEmailsMessage());
        $transport->throwExceptions()->process();

        $emails = $this->em->getRepository(DebugIncomingEmail::class)->findAll();
        $this->assertCount(2, $emails);

        $ids = array_map(fn(DebugIncomingEmail $e) => $e->getId(), $emails);
        $this->assertContains($email4->getId(), $ids);
        $this->assertContains($email5->getId(), $ids);
    }

}
