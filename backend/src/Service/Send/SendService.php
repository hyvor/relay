<?php

namespace App\Service\Send;

use App\Entity\Domain;
use App\Entity\Project;
use App\Entity\Queue;
use App\Entity\Send;
use App\Entity\SendRecipient;
use App\Entity\Type\SendRecipientStatus;
use App\Entity\Type\SendRecipientType;
use App\Repository\SendRepository;
use App\Service\Ip\IpSelector;
use App\Service\Send\Dto\SendingAttachment;
use App\Service\Send\Exception\EmailTooLargeException;
use App\Service\Send\Exception\SendContentStorageException;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockAwareTrait;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Mime\Address;

class SendService
{
    use ClockAwareTrait;

    public function __construct(
        private EntityManagerInterface $em,
        private EventDispatcherInterface $ed,
        private EmailBuilder $emailBuilder,
        private SendRepository $sendRepository,
        private RecipientFactory $recipientFactory,
        private IpSelector $ipSelector,
        private SendContentStorage $sendContentStorage,
    ) {}

    /**
     * @return ArrayCollection<int, Send>
     */
    public function getSends(
        ?Project $project,
        ?SendRecipientStatus $status,
        ?string $fromSearch,
        ?string $toSearch,
        ?string $subjectSearch,
        ?string $dateFromSearch,
        ?string $dateToSearch,
        int $limit,
        ?int $beforeId
    ): ArrayCollection {
        $qb = $this->sendRepository->createQueryBuilder('s');

        $qb
            ->distinct()
            ->leftJoin('s.ip_address', 'ip')
            ->addSelect('ip')
            ->setMaxResults($limit)
            ->orderBy('s.id', 'DESC');

        if ($project !== null) {
            $qb->andWhere('s.project = :project')
                ->setParameter('project', $project);
        } else {
            $qb->innerJoin('s.project', 'project')
                ->addSelect('project');
        }

        if ($beforeId !== null) {
            $qb->andWhere('s.id < :beforeId')
                ->setParameter('beforeId', $beforeId);
        }

        if ($status !== null || $toSearch !== null) {
            $qb->join('s.recipients', 'r');
        }

        if ($status !== null) {
            $qb->andWhere('r.status = :status')
                ->setParameter('status', $status->value);
        }

        if ($fromSearch !== null) {
            $qb->andWhere('s.from_address LIKE :fromSearch')
                ->setParameter('fromSearch', '%' . $fromSearch . '%');
        }

        if ($toSearch !== null) {
            $qb->andWhere('r.address LIKE :toSearch')
                ->setParameter('toSearch', '%' . $toSearch . '%');
        }

        if ($subjectSearch !== null) {
            $qb->andWhere('LOWER(s.subject) LIKE LOWER(:subjectSearch)')
                ->setParameter('subjectSearch', '%' . strtolower($subjectSearch) . '%');
        }

        if ($dateFromSearch !== null) {
            $qb->andWhere('s.created_at >= :dateFromSearch')
                ->setParameter('dateFromSearch', $dateFromSearch);
        }

        if ($dateToSearch !== null) {
            $qb->andWhere('s.created_at <= :dateToSearch')
                ->setParameter('dateToSearch', $dateToSearch);
        }

        /** @var Send[] $results */
        $results = $qb->getQuery()->getResult();

        return new ArrayCollection($results);
    }

    public function getSendByUuid(string $uuid): ?Send
    {
        return $this->em->getRepository(Send::class)->findOneBy(['uuid' => $uuid]);
    }

    /**
     * @param Address[] $to
     * @param Address[] $cc
     * @param Address[] $bcc
     * @param array<string, string> $customHeaders
     * @param array<SendingAttachment> $attachments
     * @throws EmailTooLargeException
     * @throws SendContentStorageException
     */
    public function createSend(
        Project $project,
        Domain $domain,
        Queue $queue,
        Address $from,
        array $to,
        array $cc,
        array $bcc,
        ?string $subject,
        ?string $bodyHtml,
        ?string $bodyText,
        array $customHeaders,
        array $attachments,
    ): Send {
        [
            'raw' => $rawEmail,
            'uuid' => $uuid,
            'messageId' => $messageId
        ] = $this->emailBuilder->build(
            $domain,
            $from,
            $to,
            $cc,
            $bcc,
            $subject,
            $bodyHtml,
            $bodyText,
            $customHeaders,
            $attachments
        );

        $send = new Send();
        $send->setUuid($uuid);
        $send->setCreatedAt($this->now());
        $send->setUpdatedAt($this->now());
        $send->setSendAfter($this->now());
        $send->setProject($project);
        $send->setDomain($domain);
        $send->setQueue($queue);
        $send->setQueueName($queue->getFullName());
        $send->setFromAddress($from->getAddress());
        $send->setFromName($from->getName());
        $send->setSubject($subject);
        $send->setHeaders($customHeaders);
        $send->setMessageId($messageId);
        $send->setSizeBytes(strlen($rawEmail));

        $this->sendContentStorage->store($uuid, $rawEmail);

        $this->em->persist($send);

        [$shouldQueue, $events] = $this->recipientFactory->create(
            $send,
            [
                [SendRecipientType::TO, $to],
                [SendRecipientType::CC, $cc],
                [SendRecipientType::BCC, $bcc],
            ],
        );
        $send->setQueued($shouldQueue);

        $recipientCount = $send->getRecipients()->filter(
            fn(SendRecipient $r) => $r->getStatus() === SendRecipientStatus::QUEUED
        )->count();

        $send->setIpAddress($this->ipSelector->selectForQueue($queue, $recipientCount));

        $this->em->flush();

        foreach ($events as $event) {
            $this->ed->dispatch($event);
        }

        return $send;
    }


    /**
     * @param int[]|null $recipientIds If provided, only retry these recipient IDs
     * @return int Number of re-queued recipients
     */
    public function retrySend(Send $send, ?\DateTimeImmutable $sendAfter, ?array $recipientIds = null): int
    {
        $failedRecipients = $send->getRecipients()->filter(
            fn(SendRecipient $r) => $r->getStatus() === SendRecipientStatus::FAILED
        );

        if ($recipientIds !== null) {
            $failedRecipients = $failedRecipients->filter(
                fn(SendRecipient $r) => in_array($r->getId(), $recipientIds, true)
            );
        }

        foreach ($failedRecipients as $recipient) {
            $recipient->setStatus(SendRecipientStatus::QUEUED);
            $recipient->setTryCount(0);
        }

        $send->setQueued(true);
        $send->setSendAfter($sendAfter ?? $this->now());
        $send->setUpdatedAt($this->now());

        $this->em->flush();

        return $failedRecipients->count();
    }

    public function sendNow(Send $send): void
    {
        $send->setSendAfter($this->now());
        $send->setUpdatedAt($this->now());

        $this->em->flush();
    }

    /**
     * @return array{sends_24h_count: int, recipients_24h_count: int, recipients_24h_accepted_count: int, recipients_24h_bounced_count: int, recipients_24h_complained_count: int, recipients_24h_failed_count: int, recipients_24h_suppressed_count: int}
     */
    public function getLast24HoursSendCount(): array
    {
        $conn = $this->em->getConnection();
        $sql = <<<SQL
        SELECT
            -- Sends in last 24h
            COUNT(DISTINCT s.id) AS sends_24h_count,

            -- Recipients by status in last 24h
            COUNT(r.id) AS recipients_24h_count,
            COUNT(CASE WHEN r.status = 'accepted'   THEN 1 END) AS recipients_24h_accepted_count,
            COUNT(CASE WHEN r.status = 'bounced'    THEN 1 END) AS recipients_24h_bounced_count,
            COUNT(CASE WHEN r.status = 'complained' THEN 1 END) AS recipients_24h_complained_count,
            COUNT(CASE WHEN r.status = 'failed'     THEN 1 END) AS recipients_24h_failed_count,
            COUNT(CASE WHEN r.status = 'suppressed' THEN 1 END) AS recipients_24h_suppressed_count
        FROM sends s
        LEFT JOIN send_recipients r ON r.send_id = s.id
        WHERE s.created_at >= NOW() - INTERVAL '24 hours';
        SQL;

        $stmt = $conn->prepare($sql);
        $result = $stmt->executeQuery();
        /** @var array<string, ?int> $data */
        $data = $result->fetchAssociative();

        return [
            'sends_24h_count' => $data['sends_24h_count'] ?? 0,
            'recipients_24h_count' => $data['recipients_24h_count'] ?? 0,
            'recipients_24h_accepted_count' => $data['recipients_24h_accepted_count'] ?? 0,
            'recipients_24h_bounced_count' => $data['recipients_24h_bounced_count'] ?? 0,
            'recipients_24h_complained_count' => $data['recipients_24h_complained_count'] ?? 0,
            'recipients_24h_failed_count' => $data['recipients_24h_failed_count'] ?? 0,
            'recipients_24h_suppressed_count' => $data['recipients_24h_suppressed_count'] ?? 0,
        ];
    }
}
