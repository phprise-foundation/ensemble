<?php

declare(strict_types=1);

namespace App\Domain\Security;

use App\Domain\Tenancy\Login;
use App\Domain\Tenancy\UserId;
use App\Domain\Tenancy\WorkspaceId;
use DateTimeImmutable;

final readonly class CredentialAudit
{
    public function __construct(
        private CredentialAuditId $id,
        private WorkspaceId $workspaceId,
        private UserId $actorId,
        private Login $actorLogin,
        private CredentialAction $action,
        private CredentialScope $scope,
        private SecretName $credentialName,
        private ?DateTimeImmutable $createdAt = null,
    ) {
    }

    public function id(): CredentialAuditId
    {
        return $this->id;
    }

    public function workspaceId(): WorkspaceId
    {
        return $this->workspaceId;
    }

    public function actorId(): UserId
    {
        return $this->actorId;
    }

    public function actorLogin(): Login
    {
        return $this->actorLogin;
    }

    public function action(): CredentialAction
    {
        return $this->action;
    }

    public function scope(): CredentialScope
    {
        return $this->scope;
    }

    public function credentialName(): SecretName
    {
        return $this->credentialName;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt ?? new DateTimeImmutable();
    }

    public function timestamp(): DateTimeImmutable
    {
        return $this->createdAt();
    }
}
