<?php

declare(strict_types=1);

namespace App\Application\Tenancy;

use App\Domain\Contract\Tenancy\WorkspacePurger;
use App\Domain\Runner\WorkdirPaths;
use App\Domain\Tenancy\User;
use App\Domain\Tenancy\WorkspaceId;
use Throwable;

final readonly class DeleteWorkspace
{
    public function __construct(
        private WorkspacePurger $purger,
        private WorkdirPaths $workdirs,
        private WorkspaceGuard $guard,
    ) {
    }

    public function execute(User $actor, WorkspaceId $workspaceId): void
    {
        $this->guard->assertManager($actor, $workspaceId);
        $this->purger->purge($workspaceId);
        try {
            $this->workdirs->removeWorkspace($workspaceId);
        } catch (Throwable) {
        }
    }
}
