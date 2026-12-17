<?php

namespace App\Api\Console\Input;

use App\Entity\Type\SendRecipientStatus;

class GetSendsInput
{
    public int $limit = 50;

    public ?int $before_id = null;

    public ?SendRecipientStatus $status = null;

    public ?string $from_search = null;

    public ?string $to_search = null;

    public ?string $subject_search = null;

    public ?string $date_from_search = null;

    public ?string $date_to_search = null;
}
