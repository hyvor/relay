<?php

namespace App\Api\Console\Input;

use App\Entity\Type\SuppressionReason;

class GetSuppressionsInput
{
    public int $limit = 50;

    public int $offset = 0;

    public ?string $email = null;

    public ?SuppressionReason $reason = null;
}
