<?php

declare(strict_types=1);

namespace App\Application\Kanban;

use App\Domain\Contract\Kanban\StorageUsage;
use App\Domain\Contract\Kanban\WorkdirRepository;
use App\Domain\Kanban\WorkdirStorage;
use App\Domain\Runner\WorkdirPaths;
use App\Domain\Tenancy\WorkspaceId;

final readonly class WorkspaceStorage implements StorageUsage
{
    public function __construct(
        private WorkdirRepository $workdirs,
        private WorkdirPaths $paths,
    ) {
    }

    #[\Override]
    public function usedBytes(WorkspaceId $workspaceId): int
    {
        $bytes = 0;
        foreach ($this->workdirs->forWorkspace($workspaceId) as $workdir) {
            if ($workdir->storage() !== WorkdirStorage::Hot) {
                continue;
            }
            $bytes += $this->paths->size($workspaceId, $workdir->id());
        }

        return $bytes;
    }
}
