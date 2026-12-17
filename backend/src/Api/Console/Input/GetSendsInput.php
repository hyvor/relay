<?php

namespace App\Api\Console\Input;

use App\Entity\Type\SendRecipientStatus;

class GetSendsInput
{
    public int $limit = 50;

    public ?int $before_id = null;

    public ?SendRecipientStatus $status = null;

    public ?string $from = null;

    public ?string $to = null;

    public ?string $subject = null;

    public ?string $date_from = null;

    public ?string $date_to = null;
}
