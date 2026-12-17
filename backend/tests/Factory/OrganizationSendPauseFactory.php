<?php

namespace App\Tests\Factory;

use App\Entity\OrganizationSendPause;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<OrganizationSendPause>
 */
final class OrganizationSendPauseFactory extends PersistentObjectFactory
{
    public function __construct()
    {
        parent::__construct();
    }

    public static function class(): string
    {
        return OrganizationSendPause::class;
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array
    {
        return [
            'organization_id' => 1,
            'created_at' => new \DateTimeImmutable(),
        ];
    }
}
