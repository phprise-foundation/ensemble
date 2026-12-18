<?php

declare(strict_types=1);

namespace App\Domain\Contract\Security;

use App\Domain\Tenancy\WorkspaceId;

interface ScopedCredentialCounter
{
    public function countInWorkspace(WorkspaceId $workspaceId): int;
}
