<?php

namespace App\Api\Console\Input;

use App\Service\ApiKey\ApiKeyService;
use App\Util\OptionalPropertyTrait;
use App\Validator\AllowedIpsConstraint;
use Symfony\Component\Validator\Constraints as Assert;

class UpdateApiKeyInput
{
    use OptionalPropertyTrait;

    #[Assert\Length(max: 255)]
    public string $name;

    public bool $is_enabled;

    /**
     * @var list<string>
     */
    #[Assert\Type('array')]
    #[Assert\All([
        new Assert\Choice(callback: 'getScopeValues'),
    ])]
    public array $scopes;

    /**
     * @var list<string>
     */
    #[Assert\Type('array')]
    #[Assert\All([
        new Assert\Type('string'),
    ])]
    #[AllowedIpsConstraint]
    public array $allowed_ips;

    /**
     * @return list<string>
     */
    public static function getScopeValues(): array
    {
        return ApiKeyService::getAllowedScopes();
    }
}
