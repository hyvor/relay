<?php

namespace App\Entity;

use App\Entity\Type\ProjectSendType;
use App\Repository\ProjectRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ProjectRepository::class)]
#[ORM\Table(name: 'projects')]
class Project
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private int $id;

    #[ORM\Column(type: 'string', length: 255, nullable: false)]
    private string $name;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $created_at;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $updated_at;

    #[ORM\Column(type: 'string', enumType: ProjectSendType::class)]
    private ProjectSendType $send_type;

    #[ORM\Column(nullable: true)]
    private ?int $organization_id = null;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $created_by_source = null;

    #[ORM\ManyToOne(targetEntity: Queue::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Queue $queue = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $send_paused_at = null;

    public function __construct() {}

    public function getId(): int
    {
        return $this->id;
    }

    public function setId(int $id): static
    {
        $this->id = $id;
        return $this;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;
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

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updated_at;
    }

    public function setUpdatedAt(\DateTimeImmutable $updatedAt): static
    {
        $this->updated_at = $updatedAt;
        return $this;
    }

    public function getSendType(): ProjectSendType
    {
        return $this->send_type;
    }

    public function setSendType(ProjectSendType $sendType): static
    {
        $this->send_type = $sendType;
        return $this;
    }

    public function getOrganizationId(): ?int
    {
        return $this->organization_id;
    }

    public function setOrganizationId(?int $organization_id): static
    {
        $this->organization_id = $organization_id;
        return $this;
    }

    public function getCreatedBySource(): ?string
    {
        return $this->created_by_source;
    }

    public function setCreatedBySource(?string $created_by_source): static
    {
        $this->created_by_source = $created_by_source;
        return $this;
    }

    public function getQueue(): ?Queue
    {
        return $this->queue;
    }

    public function setQueue(?Queue $queue): static
    {
        $this->queue = $queue;
        return $this;
    }

    public function getSendPausedAt(): ?\DateTimeImmutable
    {
        return $this->send_paused_at;
    }

    public function setSendPausedAt(?\DateTimeImmutable $sendPausedAt): static
    {
        $this->send_paused_at = $sendPausedAt;
        return $this;
    }

    public function isSendPaused(): bool
    {
        return $this->send_paused_at !== null;
    }
}
