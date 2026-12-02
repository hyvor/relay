<?php

namespace App\Tests\Api\Local;

use App\Api\Local\Controller\LocalController;
use App\Api\Local\Input\ArfInput;
use App\Api\Local\Input\IncomingInput;
use App\Entity\DebugIncomingEmail;
use App\Entity\Send;
use App\Entity\SendFeedback;
use App\Entity\Suppression;
use App\Entity\Type\DebugIncomingEmailStatus;
use App\Entity\Type\DebugIncomingEmailType;
use App\Entity\Type\SendFeedbackType;
use App\Entity\Type\SendAttemptRecipientStatus;
use App\Entity\Type\SendRecipientStatus;
use App\Entity\Type\SuppressionReason;
use App\Service\IncomingMail\Dto\ComplaintDto;
use App\Service\IncomingMail\Event\IncomingBounceEvent;
use App\Service\IncomingMail\Event\IncomingComplaintEvent;
use App\Service\IncomingMail\IncomingMailService;
use App\Service\SendFeedback\SendFeedbackService;
use App\Tests\Case\WebTestCase;
use App\Tests\Factory\IpAddressFactory;
use App\Tests\Factory\ProjectFactory;
use App\Tests\Factory\SendAttemptFactory;
use App\Tests\Factory\SendAttemptRecipientFactory;
use App\Tests\Factory\SendFactory;
use App\Tests\Factory\SendFeedbackFactory;
use App\Tests\Factory\SendRecipientFactory;
use App\Tests\Factory\SuppressionFactory;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(LocalController::class)]
#[CoversClass(IncomingMailService::class)]
#[CoversClass(IncomingInput::class)]
#[CoversClass(ArfInput::class)]
#[CoversClass(ComplaintDto::class)]
#[CoversClass(IncomingComplaintEvent::class)]
#[CoversClass(SendFeedbackService::class)]
class IncomingComplaintTest extends WebTestCase
{
    public function test_incoming_complaint(): void
    {
        $project = ProjectFactory::createOne();
        $ipAddress = IpAddressFactory::createOne();
        $send = SendFactory::createOne([
            'project' => $project,
        ]);
        $recipient = SendRecipientFactory::createOne([
            'send' => $send,
            'address' => 'spammer@example.net'
        ]);
        SendAttemptRecipientFactory::createOne([
            'send_attempt' => SendAttemptFactory::createOne(['send' => $send, 'ip_address' => $ipAddress]),
            'send_recipient_id' => $recipient->getId(),
            'status' => SendAttemptRecipientStatus::ACCEPTED,
        ]);

        $response = $this->localApi(
            'POST',
            '/incoming',
            [
                'type' => 'complaint',
                'arf' => [
                    'ReadableText' => 'This is a test ARF',
                    'FeedbackType' => 'abuse',
                    'UserAgent' => 'SomeUserAgent/1.0',
                    'OriginalMailFrom' => 'user@example.net',
                    'OriginalRcptTo' => 'spammer@example.net',
                    'MessageId' => "{$send->getUuid()}@example.net"
                ],
                'raw_email' => 'This is a raw email content',
                'mail_from' => 'mail.from@example.com',
                'rcpt_to' => 'rcpt.to@example.com'
            ]
        );

        $this->assertResponseStatusCodeSame(200, $response);

        $suppression = $this->em->getRepository(Suppression::class)->findOneBy([
            'project' => $project,
            'reason' => SuppressionReason::COMPLAINT
        ]);

        $this->assertNotNull($suppression);
        $this->assertEquals('spammer@example.net', $suppression->getEmail());
        $this->assertEquals('This is a test ARF', $suppression->getDescription());

        $debugIncomingEmail = $this->em->getRepository(DebugIncomingEmail::class)->findOneBy([
            'type' => DebugIncomingEmailType::COMPLAINT,
            'status' => DebugIncomingEmailStatus::SUCCESS,
            'mail_from' => 'mail.from@example.com',
            'rcpt_to' => 'rcpt.to@example.com'
        ]);
        $this->assertNotNull($debugIncomingEmail);
        $this->assertSame('This is a raw email content', $debugIncomingEmail->getRawEmail());
        $this->assertNull($debugIncomingEmail->getErrorMessage());

        $this->assertSame(SendRecipientStatus::COMPLAINED, $recipient->getStatus());

        $feedback = $this->em->getRepository(SendFeedback::class)->findOneBy(['send_recipient' => $recipient]);
        $this->assertNotNull($feedback);
        $this->assertSame(SendFeedbackType::COMPLAINT, $feedback->getType());
        $this->assertSame('abuse', $feedback->getDetail());
        $this->assertSame($debugIncomingEmail->getId(), $feedback->getDebugIncomingEmail()->getId());
    }

    /**
     * @return array<string, mixed>
     */
    private function complaintPayload(Send $send, string $originalRcptTo): array
    {
        return [
            'type' => 'complaint',
            'arf' => [
                'ReadableText' => 'This is a test ARF',
                'FeedbackType' => 'abuse',
                'UserAgent' => 'SomeUserAgent/1.0',
                'OriginalMailFrom' => 'user@example.net',
                'OriginalRcptTo' => $originalRcptTo,
                'MessageId' => "{$send->getUuid()}@example.net"
            ],
            'raw_email' => 'raw',
            'mail_from' => 'from@example.com',
            'rcpt_to' => 'to@example.com'
        ];
    }
    public function test_duplicate_complaint_is_ignored(): void
    {
        $project = ProjectFactory::createOne();
        $send = SendFactory::createOne(['project' => $project]);
        $recipient = SendRecipientFactory::createOne([
            'send' => $send,
            'address' => 'spammer@example.net',
            'status' => SendRecipientStatus::COMPLAINED,
        ]);

        SendFeedbackFactory::createOne([
            'type' => SendFeedbackType::COMPLAINT,
            'sendRecipient' => $recipient,
        ]);
        SuppressionFactory::createOne([
            'project' => $project,
            'email' => 'spammer@example.net',
            'reason' => SuppressionReason::COMPLAINT,
        ]);

        $response = $this->localApi('POST', '/incoming', $this->complaintPayload($send, 'spammer@example.net'));
        $this->assertResponseStatusCodeSame(200, $response);

        $feedback = $this->em->getRepository(SendFeedback::class)->findBy(['send_recipient' => $recipient]);
        $this->assertCount(1, $feedback);

        $suppressions = $this->em->getRepository(Suppression::class)->findBy([
            'project' => $project,
            'reason' => SuppressionReason::COMPLAINT
        ]);
        $this->assertCount(1, $suppressions);
    }

    public function test_complaint_without_recipient_is_ignored(): void
    {
        $project = ProjectFactory::createOne();
        $send = SendFactory::createOne(['project' => $project]);
        $recipient = SendRecipientFactory::createOne([
            'send' => $send,
            'address' => 'spammer@example.net',
            'status' => SendRecipientStatus::ACCEPTED,
        ]);

        $response = $this->localApi('POST', '/incoming', $this->complaintPayload($send, ''));
        $this->assertResponseStatusCodeSame(200, $response);

        $this->assertCount(0, $this->em->getRepository(SendFeedback::class)->findAll());
        $this->assertSame(SendRecipientStatus::ACCEPTED, $recipient->getStatus());
        $this->assertNull($this->em->getRepository(Suppression::class)->findOneBy([
            'project' => $project,
            'reason' => SuppressionReason::COMPLAINT
        ]));
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function withRecipientUuid(array $payload, string $uuid): array
    {
        assert(is_array($payload['arf']));
        $payload['arf']['RecipientUuid'] = $uuid;
        return $payload;
    }


    public function test_complaint_with_redacted_recipient_is_matched_by_uuid(): void
    {
        $project = ProjectFactory::createOne();
        $send = SendFactory::createOne(['project' => $project]);
        $recipient = SendRecipientFactory::createOne([
            'send' => $send,
            'address' => 'spammer@example.net',
            'status' => SendRecipientStatus::ACCEPTED,
        ]);
        SendRecipientFactory::createOne([
            'send' => $send,
            'address' => 'other@example.net',
            'status' => SendRecipientStatus::ACCEPTED,
        ]);

        $payload = $this->complaintPayload($send, '');
        $payload = $this->withRecipientUuid($payload, $recipient->getUuid());

        $response = $this->localApi('POST', '/incoming', $payload);
        $this->assertResponseStatusCodeSame(200, $response);

        $this->assertSame(SendRecipientStatus::COMPLAINED, $recipient->getStatus());
        $this->assertNotNull($this->em->getRepository(SendFeedback::class)->findOneBy(['send_recipient' => $recipient]));

        // the suppression uses the stored address, not the (redacted) one in the report
        $suppression = $this->em->getRepository(Suppression::class)->findOneBy([
            'project' => $project,
            'reason' => SuppressionReason::COMPLAINT
        ]);
        $this->assertNotNull($suppression);
        $this->assertSame('spammer@example.net', $suppression->getEmail());
    }

    public function test_complaint_uuid_of_another_send_is_not_used(): void
    {
        $project = ProjectFactory::createOne();
        $send = SendFactory::createOne(['project' => $project]);
        $otherSend = SendFactory::createOne(['project' => $project]);
        $otherRecipient = SendRecipientFactory::createOne([
            'send' => $otherSend,
            'address' => 'spammer@example.net',
            'status' => SendRecipientStatus::ACCEPTED,
        ]);

        $payload = $this->complaintPayload($send, '');
        $payload = $this->withRecipientUuid($payload, $otherRecipient->getUuid());

        $response = $this->localApi('POST', '/incoming', $payload);
        $this->assertResponseStatusCodeSame(200, $response);

        $this->assertSame(SendRecipientStatus::ACCEPTED, $otherRecipient->getStatus());
        $this->assertCount(0, $this->em->getRepository(SendFeedback::class)->findAll());
    }

    public function test_complaint_with_invalid_recipient_uuid_falls_back_to_email(): void
    {
        $project = ProjectFactory::createOne();
        $send = SendFactory::createOne(['project' => $project]);
        $recipient = SendRecipientFactory::createOne([
            'send' => $send,
            'address' => 'spammer@example.net',
            'status' => SendRecipientStatus::ACCEPTED,
        ]);

        $payload = $this->complaintPayload($send, 'spammer@example.net');
        $payload = $this->withRecipientUuid($payload, 'not-a-uuid');

        $response = $this->localApi('POST', '/incoming', $payload);
        $this->assertResponseStatusCodeSame(200, $response);

        $this->assertSame(SendRecipientStatus::COMPLAINED, $recipient->getStatus());
    }

    public function test_incoming_complaint_arf_missing_error_provided(): void
    {
        $project = ProjectFactory::createOne();
        $response = $this->localApi(
            'POST',
            '/incoming',
            [
                'type' => 'complaint',
                'error' => 'ARF missing',
                'raw_email' => 'raw',
                'mail_from' => 'from@example.com',
                'rcpt_to' => 'to@example.com',
            ]
        );
        $this->assertResponseStatusCodeSame(200, $response);
        $debugIncomingEmail = $this->em->getRepository(DebugIncomingEmail::class)->findOneBy([
            'type' => DebugIncomingEmailType::COMPLAINT,
            'status' => DebugIncomingEmailStatus::FAILED,
            'mail_from' => 'from@example.com',
            'rcpt_to' => 'to@example.com',
        ]);
        $this->assertNotNull($debugIncomingEmail);
        $this->assertSame('raw', $debugIncomingEmail->getRawEmail());
        $this->assertSame('ARF missing', $debugIncomingEmail->getErrorMessage());
        $suppression = $this->em->getRepository(Suppression::class)->findOneBy([
            'project' => $project,
            'reason' => SuppressionReason::COMPLAINT
        ]);
        $this->assertNull($suppression);
    }

    public function test_incoming_complaint_invalid_message_id(): void
    {
        $project = ProjectFactory::createOne();
        $send = SendFactory::createOne(['project' => $project]);
        $response = $this->localApi(
            'POST',
            '/incoming',
            [
                'type' => 'complaint',
                'arf' => [
                    'ReadableText' => 'Invalid MessageId',
                    'FeedbackType' => 'abuse',
                    'UserAgent' => 'UA',
                    'OriginalMailFrom' => 'user@example.net',
                    'OriginalRcptTo' => 'spammer@example.net',
                    'MessageId' => 'invalid-message-id'
                ],
                'raw_email' => 'raw',
                'mail_from' => 'from@example.com',
                'rcpt_to' => 'to@example.com',
            ]
        );
        $this->assertResponseStatusCodeSame(200, $response);
        $debugIncomingEmail = $this->em->getRepository(DebugIncomingEmail::class)->findOneBy([
            'type' => DebugIncomingEmailType::COMPLAINT,
            'status' => DebugIncomingEmailStatus::SUCCESS,
            'mail_from' => 'from@example.com',
            'rcpt_to' => 'to@example.com',
        ]);
        $this->assertNotNull($debugIncomingEmail);
        $suppression = $this->em->getRepository(Suppression::class)->findOneBy([
            'project' => $project,
            'reason' => SuppressionReason::COMPLAINT
        ]);
        $this->assertNull($suppression);
    }

    public function test_incoming_complaint_send_not_found(): void
    {
        $project = ProjectFactory::createOne();
        $response = $this->localApi(
            'POST',
            '/incoming',
            [
                'type' => 'complaint',
                'arf' => [
                    'ReadableText' => 'Send not found',
                    'FeedbackType' => 'abuse',
                    'UserAgent' => 'UA',
                    'OriginalMailFrom' => 'user@example.net',
                    'OriginalRcptTo' => 'spammer@example.net',
                    'MessageId' => '123e4567-e89b-12d3-a456-426614174000@example.net'
                ],
                'raw_email' => 'raw',
                'mail_from' => 'from@example.com',
                'rcpt_to' => 'to@example.com',
            ]
        );
        $this->assertResponseStatusCodeSame(200, $response);
        $debugIncomingEmail = $this->em->getRepository(DebugIncomingEmail::class)->findOneBy([
            'type' => DebugIncomingEmailType::COMPLAINT,
            'status' => DebugIncomingEmailStatus::SUCCESS,
            'mail_from' => 'from@example.com',
            'rcpt_to' => 'to@example.com',
        ]);
        $this->assertNotNull($debugIncomingEmail);
        $suppression = $this->em->getRepository(Suppression::class)->findOneBy([
            'project' => $project,
            'reason' => SuppressionReason::COMPLAINT
        ]);
        $this->assertNull($suppression);
    }
}
