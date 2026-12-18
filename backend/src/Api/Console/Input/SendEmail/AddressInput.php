<?php

namespace App\Api\Console\Input\SendEmail;

class AddressInput
{
    public string $email;

    public ?string $name = null;
}
