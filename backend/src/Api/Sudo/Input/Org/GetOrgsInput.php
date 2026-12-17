<?php

namespace App\Api\Sudo\Input\Org;

use Symfony\Component\Validator\Constraints as Assert;

class GetOrgsInput
{

    #[Assert\PositiveOrZero]
    #[Assert\LessThanOrEqual(100)]
    public int $limit = 50;

    public ?int $before_id = null;

    /**
     * Only list organizations with sending paused
     */
    public bool $send_paused = false;

}
