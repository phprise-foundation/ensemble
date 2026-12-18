<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'credential_audits')]
#[ORM\Index(name: 'idx_credential_audits_scope', columns: ['workspace_id', 'scope_type', 'scope_id'])]
#[ORM\Index(name: 'idx_credential_audits_workspace', columns: ['workspace_id'])]
final class CredentialAuditRecord
{
    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 32)]
    private string $id;

    #[ORM\Column(name: 'workspace_id', type: 'string', length: 32)]
    private string $workspaceId;

    #[ORM\Column(name: 'actor_id', type: 'string', length: 32)]
    private string $actorId;

    #[ORM\Column(name: 'actor_login', type: 'string', length: 64)]
    private string $actorLogin;

    #[ORM\Column(type: 'string', length: 16)]
    private string $action;

    #[ORM\Column(name: 'scope_type', type: 'string', length: 16)]
    private string $scopeType;

    #[ORM\Column(name: 'scope_id', type: 'string', length: 80)]
    private string $scopeId;

    #[ORM\Column(name: 'credential_name', type: 'string', length: 80)]
    private string $credentialName;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private DateTimeImmutable $createdAt;

    public function __construct(
        string $id,
        string $workspaceId,
        string $actorId,
        string $actorLogin,
        string $action,
        string $scopeType,
        string $scopeId,
        string $credentialName,
        DateTimeImmutable $createdAt,
    ) {
        $this->id = $id;
        $this->workspaceId = $workspaceId;
        $this->actorId = $actorId;
        $this->actorLogin = $actorLogin;
        $this->action = $action;
        $this->scopeType = $scopeType;
        $this->scopeId = $scopeId;
        $this->credentialName = $credentialName;
        $this->createdAt = $createdAt;
    }

    public function id(): string
    {
        return $this->id;
    }

    public function workspaceId(): string
    {
        return $this->workspaceId;
    }

    public function actorId(): string
    {
        return $this->actorId;
    }

    public function actorLogin(): string
    {
        return $this->actorLogin;
    }

    public function action(): string
    {
        return $this->action;
    }

    public function scopeType(): string
    {
        return $this->scopeType;
    }

    public function scopeId(): string
    {
        return $this->scopeId;
    }

    public function credentialName(): string
    {
        return $this->credentialName;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}
