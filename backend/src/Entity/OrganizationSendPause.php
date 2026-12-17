<?php

namespace App\Entity;

use App\Repository\OrganizationSendPauseRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Sending is paused for an organization while a row exists for it.
 */
#[ORM\Entity(repositoryClass: OrganizationSendPauseRepository::class)]
#[ORM\Table(name: 'organization_send_pauses')]
class OrganizationSendPause
{
    #[ORM\Id]
    #[ORM\Column(type: 'bigint')]
    private int $organization_id;

    #[ORM\Column]
    private \DateTimeImmutable $created_at;

    public function getOrganizationId(): int
    {
        return (int)$this->organization_id;
    }

    public function setOrganizationId(int $organizationId): static
    {
        $this->organization_id = $organizationId;
        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->created_at;
    }

    public function setCreatedAt(\DateTimeImmutable $createdAt): static
    {
        $this->created_at = $createdAt;
        return $this;
    }
}
