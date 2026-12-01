<?php

namespace App\Service\Domain\Event;

use App\Entity\Project;

class DomainCreatingEvent
{
    /**
     * Set by a listener to stop the creation of the domain.
     */
    public ?string $error = null;

    public function __construct(
        public readonly Project $project,
        public readonly string $domain,
    ) {}
}
