<?php

namespace App\Service\DebugIncomingEmail\MessageHandler;

use App\Service\DebugIncomingEmail\Message\ClearOldDebugIncomingEmailsMessage;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
class ClearOldDebugIncomingEmailsMessageHandler
{

    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function __invoke(ClearOldDebugIncomingEmailsMessage $message): void
    {
        $this->em->createQuery(<<<DQL
            DELETE FROM App\Entity\DebugIncomingEmail die
            WHERE die.created_at <= :date
        DQL)
            ->setParameter('date', new \DateTimeImmutable('-30 days'))
            ->execute();
    }

}
