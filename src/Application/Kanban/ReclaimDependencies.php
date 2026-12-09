<?php

declare(strict_types=1);

namespace App\Application\Kanban;

use App\Domain\Contract\Kanban\IssueRepository;
use App\Domain\Contract\Kanban\WorkdirRepository;
use App\Domain\Contract\Runner\RunRepository;
use App\Domain\Kanban\WorkdirKind;
use App\Domain\Runner\WorkdirPaths;
use App\Domain\Tenancy\WorkspaceId;

final readonly class ReclaimDependencies
{
    private const DIRECTORIES = [
        'vendor',
        'node_modules',
        'frontend/node_modules',
        '.venv',
        'venv',
        'target',
        'coverage',
        '.phpunit.cache',
        '.next',
        '.nuxt',
        '.turbo',
        '.gradle',
    ];

    public function __construct(
        private WorkdirRepository $workdirs,
        private IssueRepository $issues,
        private RunRepository $runs,
        private WorkdirPaths $paths,
    ) {
    }

    public function execute(WorkspaceId $workspaceId): int
    {
        $protected = $this->protectedWorkdirs($workspaceId);
        if ($protected === null) {
            return 0;
        }
        $removed = 0;
        foreach ($this->workdirs->forWorkspace($workspaceId) as $workdir) {
            if ($workdir->kind() !== WorkdirKind::Repository) {
                continue;
            }
            if (isset($protected[$workdir->id()->value()])) {
                continue;
            }
            if (! $this->paths->exists($workspaceId, $workdir->id())) {
                continue;
            }
            $base = $this->paths->path($workspaceId, $workdir->id());
            foreach (self::DIRECTORIES as $directory) {
                if (! is_dir($base . '/' . $directory)) {
                    continue;
                }
                $this->paths->removeWithin($workspaceId, $workdir->id(), $directory);
                $removed++;
            }
        }

        return $removed;
    }

    /** @return array<string, true>|null */
    private function protectedWorkdirs(WorkspaceId $workspaceId): ?array
    {
        $protected = [];
        foreach ($this->runs->activeForWorkspace($workspaceId) as $run) {
            $issue = $this->issues->findById($workspaceId, $run->issueId());
            $workdirId = $issue?->workdirId();
            if ($workdirId === null) {
                return null;
            }
            $protected[$workdirId->value()] = true;
        }

        return $protected;
    }
}
