<?php

declare(strict_types=1);

namespace App\Application\Kanban;

use App\Domain\Contract\Kanban\IssueRepository;
use App\Domain\Contract\Kanban\StatusRepository;
use App\Domain\Contract\Kanban\WorkdirRepository;
use App\Domain\Contract\Runner\RunRepository;
use App\Domain\Kanban\StatusType;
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
        private StatusRepository $statuses,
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
            if (! $issue->archived() && $workdir->lastActivityAt() > $threshold) {
                $skipped++;
                continue;
            }
            if ($this->runs->activeForIssue($issue->id()) !== null) {
                $skipped++;
                continue;
            }
            [$state, $bytes] = $this->archiveOne($workdir, $now);
            if ($state === 'failed') {
                $failed++;
                continue;
            }
            $archived++;
            $freedBytes += $bytes;
        }

        return new ArchiveWorkdirsReport($archived, $skipped, $failed, $freedBytes);
    }

    public function executeCompleted(?WorkspaceId $workspaceId, DateTimeImmutable $now): ArchiveWorkdirsReport
    {
        $workdirs = $workspaceId === null ? $this->workdirs->all() : $this->workdirs->forWorkspace($workspaceId);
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
            $status = $this->statuses->find($workdir->workspaceId(), $issue->statusId());
            if ($status === null || $status->type() !== StatusType::Final) {
                $skipped++;
                continue;
            }
            if ($this->runs->activeForIssue($issue->id()) !== null) {
                $skipped++;
                continue;
            }
            [$state, $bytes] = $this->archiveOne($workdir, $now);
            if ($state === 'failed') {
                $failed++;
                continue;
            }
            $archived++;
            $freedBytes += $bytes;
        }

        return new ArchiveWorkdirsReport($archived, $skipped, $failed, $freedBytes);
    }

    /** @return array{0: string, 1: int} */
    private function archiveOne(Workdir $workdir, DateTimeImmutable $now): array
    {
        $workspaceId = $workdir->workspaceId();
        $path = $this->paths->path($workspaceId, $workdir->id());
        if (! $this->paths->exists($workspaceId, $workdir->id())) {
            $this->markArchived($workdir, $now);

            return ['archived', 0];
        }
        if (! $this->vcs->isPublished($workdir, $path)) {
            $preserved = $this->vcs->preserve($workdir, $path);
            if (! $preserved->ok || ! $this->vcs->isPublished($workdir, $path)) {
                return ['failed', 0];
            }
        }
        $bytes = $this->paths->size($workspaceId, $workdir->id());
        $this->paths->remove($workspaceId, $workdir->id());
        $this->markArchived($workdir, $now);

        return ['archived', $bytes];
    }

    private function markArchived(Workdir $workdir, DateTimeImmutable $now): void
    {
        $workdir->archive($now);
        $this->workdirs->update($workdir);
    }
}
