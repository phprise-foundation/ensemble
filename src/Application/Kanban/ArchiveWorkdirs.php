<?php

declare(strict_types=1);

namespace App\Application\Kanban;

use App\Domain\Contract\Kanban\IssueRepository;
use App\Domain\Contract\Kanban\WorkdirRepository;
use App\Domain\Contract\Runner\RunRepository;
use App\Domain\Kanban\Workdir;
use App\Domain\Kanban\WorkdirKind;
use App\Domain\Kanban\WorkdirStorage;
use App\Domain\Runner\WorkdirPaths;
use App\Domain\Runner\WorkdirVcs;
use App\Domain\Tenancy\WorkspaceId;
use DateTimeImmutable;

/** @psalm-api */
final readonly class ArchiveWorkdirs
{
    public function __construct(
        private WorkdirRepository $workdirs,
        private IssueRepository $issues,
        private RunRepository $runs,
        private WorkdirVcs $vcs,
        private WorkdirPaths $paths,
    ) {
    }

    public function execute(?WorkspaceId $workspaceId, DateTimeImmutable $now, int $retentionDays = 7): ArchiveWorkdirsReport
    {
        $workdirs = $workspaceId === null ? $this->workdirs->all() : $this->workdirs->forWorkspace($workspaceId);
        $threshold = $now->modify('-' . $retentionDays . ' days');
        $archived = 0;
        $skipped = 0;
        $failed = 0;
        $freedBytes = 0;

        foreach ($workdirs as $workdir) {
            if ($workdir->storage() === WorkdirStorage::Archived || $workdir->kind() !== WorkdirKind::Repository) {
                $skipped++;
                continue;
            }
            $issue = $this->issues->findById($workdir->workspaceId(), $workdir->ownerIssueId());
            if ($issue === null) {
                $skipped++;
                continue;
            }
            if (!$issue->archived() && $workdir->lastActivityAt() > $threshold) {
                $skipped++;
                continue;
            }
            if ($this->runs->activeForIssue($issue->id()) !== null) {
                $skipped++;
                continue;
            }

            $path = $this->paths->path($workdir->workspaceId(), $workdir->id());
            if (!$this->paths->exists($workdir->workspaceId(), $workdir->id())) {
                $this->markArchived($workdir, $now);
                $archived++;
                continue;
            }
            if (!$this->vcs->isPublished($workdir, $path)) {
                $preserved = $this->vcs->preserve($workdir, $path);
                if (!$preserved->ok || !$this->vcs->isPublished($workdir, $path)) {
                    $failed++;
                    continue;
                }
            }

            $freedBytes += $this->paths->size($workdir->workspaceId(), $workdir->id());
            $this->paths->remove($workdir->workspaceId(), $workdir->id());
            $this->markArchived($workdir, $now);
            $archived++;
        }

        return new ArchiveWorkdirsReport($archived, $skipped, $failed, $freedBytes);
    }

    private function markArchived(Workdir $workdir, DateTimeImmutable $now): void
    {
        $workdir->archive($now);
        $this->workdirs->update($workdir);
    }
}
