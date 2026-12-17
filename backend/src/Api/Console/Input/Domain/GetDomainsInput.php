<?php

namespace App\Api\Console\Input\Domain;

class GetDomainsInput
{
    public int $limit = 50;

    public int $offset = 0;

    public ?string $search = null;
}
