<?php

namespace App\Service\Project\Event;

class ProjectCreatingEvent
{
    /**
     * Set by a listener to stop the creation of the project.
     */
    public ?string $error = null;

    public function __construct(
        public ?int $userId,
        public int $organizationId = 0,
        public bool $isSystemProject = false,
    ) {}
}
