<?php

namespace App\Api\Sudo\Object;

use App\Entity\OrganizationSendPause;
use Hyvor\Internal\Auth\Dto\Organization;

/**
 * An organization as Relay sees it: the id, the details resolved from HYVOR core
 * (null if they could not be resolved), and the Relay-side state.
 */
class OrgObject
{
    public int $id;
    public ?OrganizationObject $org;
    public int $projects_count;
    public ?int $send_paused_at;

    public function __construct(
        int $id,
        ?Organization $organization,
        int $projectsCount,
        ?OrganizationSendPause $sendPause,
    ) {
        $this->id = $id;
        $this->org = $organization !== null ? new OrganizationObject($organization) : null;
        $this->projects_count = $projectsCount;
        $this->send_paused_at = $sendPause?->getCreatedAt()->getTimestamp();
    }
}
