<?php

namespace App\Entity\Type;

enum WebhookDeliveryStatus: string
{
    case PENDING = 'pending';
    case PROCESSING = 'processing';
    case DELIVERED = 'delivered';
    case FAILED = 'failed';
}