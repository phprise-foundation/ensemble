<?php

declare(strict_types=1);

namespace App\Domain\Contract\Kanban;

use App\Domain\Tenancy\WorkspaceId;

interface StorageUsage
{
    public function usedBytes(WorkspaceId $workspaceId): int;
}
