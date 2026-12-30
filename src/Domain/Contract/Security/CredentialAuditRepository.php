<?php

declare(strict_types=1);

namespace App\Domain\Contract\Security;

use App\Domain\Security\CredentialAudit;
use App\Domain\Security\CredentialScope;
use App\Domain\Tenancy\WorkspaceId;

interface CredentialAuditRepository
{
    public function append(CredentialAudit $audit): void;

    /** @return list<CredentialAudit> */
    public function forScope(WorkspaceId $workspaceId, CredentialScope $scope): array;

    /** @return list<CredentialAudit> */
    public function all(WorkspaceId $workspaceId): array;
}
