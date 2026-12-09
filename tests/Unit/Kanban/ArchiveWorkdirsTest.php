<?php

declare(strict_types=1);

namespace App\Tests\Unit\Kanban;

use App\Application\Kanban\ArchiveWorkdirs;
use App\Domain\Contract\Kanban\IssueRepository;
use App\Domain\Contract\Kanban\StatusRepository;
use App\Domain\Contract\Kanban\WorkdirRepository;
use App\Domain\Contract\Runner\RunRepository;
use App\Domain\Kanban\Issue;
use App\Domain\Kanban\IssueId;
use App\Domain\Kanban\IssueKey;
use App\Domain\Kanban\IssueTypeId;
use App\Domain\Kanban\Position;
use App\Domain\Kanban\Slug;
use App\Domain\Kanban\Status;
use App\Domain\Kanban\StatusId;
use App\Domain\Kanban\StatusType;
use App\Domain\Kanban\Workdir;
use App\Domain\Kanban\WorkdirId;
use App\Domain\Kanban\WorkdirKind;
use App\Domain\Kanban\WorkdirStorage;
use App\Domain\Kanban\WorkflowId;
use App\Domain\Runner\Run;
use App\Domain\Runner\RunId;
use App\Domain\Runner\WorkdirPaths;
use App\Domain\Runner\WorkdirVcs;
use App\Domain\Team\AgentId;
use App\Domain\Tenancy\WorkspaceId;
use App\Domain\Vcs\GitRepositoryId;
use DateTimeImmutable;
use Override;
use PHPUnit\Framework\TestCase;

final class ArchiveWorkdirsTest extends TestCase
{
    public function testArchivesAWorkdirWhenTheOwnerIssueIsFinal(): void
    {
        [$workspace, $workdir, $issue, $status] = $this->fixture();
        $paths = new ArchivePathsForTest();
        $service = $this->service($workdir, $issue, $status, $paths, null);

        $report = $service->executeCompleted($workspace, new DateTimeImmutable());

        self::assertSame(1, $report->archived);
        self::assertSame(100, $report->freedBytes);
        self::assertSame(WorkdirStorage::Archived, $workdir->storage());
        self::assertSame(['var/workdirs/x'], $paths->removed);
    }

    public function testKeepsTheWorkdirWhileARunIsActive(): void
    {
        [$workspace, $workdir, $issue, $status] = $this->fixture();
        $paths = new ArchivePathsForTest();
        $run = new Run(RunId::generate(), $workspace, AgentId::generate(), $issue->id());
        $service = $this->service($workdir, $issue, $status, $paths, $run);

        $report = $service->executeCompleted($workspace, new DateTimeImmutable());

        self::assertSame(0, $report->archived);
        self::assertSame(WorkdirStorage::Hot, $workdir->storage());
        self::assertSame([], $paths->removed);
    }

    /** @return array{0: WorkspaceId, 1: Workdir, 2: Issue, 3: Status} */
    private function fixture(): array
    {
        $workspace = WorkspaceId::generate();
        $workdir = new Workdir(
            WorkdirId::generate(),
            $workspace,
            IssueId::generate(),
            WorkdirKind::Repository,
            new GitRepositoryId(str_repeat('a', 32)),
            'feat/KAN-1-demo',
        );
        $status = new Status(
            StatusId::generate(),
            $workspace,
            WorkflowId::generate(),
            Slug::fromName('Done'),
            'Done',
            StatusType::Final,
            '#6b778c',
            new Position(30),
        );
        $issue = new Issue(
            $workdir->ownerIssueId(),
            new IssueKey('KAN-1'),
            $workspace,
            IssueTypeId::generate(),
            $status->id(),
            'Done',
            '',
            'admin',
            workdirId: $workdir->id(),
        );

        return [$workspace, $workdir, $issue, $status];
    }

    private function service(
        Workdir $workdir,
        Issue $issue,
        Status $status,
        ArchivePathsForTest $paths,
        ?Run $active,
    ): ArchiveWorkdirs {
        $workdirs = $this->createStub(WorkdirRepository::class);
        $workdirs->method('forWorkspace')->willReturn([$workdir]);
        $issues = $this->createStub(IssueRepository::class);
        $issues->method('findById')->willReturn($issue);
        $runs = $this->createStub(RunRepository::class);
        $runs->method('activeForIssue')->willReturn($active);
        $statuses = $this->createStub(StatusRepository::class);
        $statuses->method('find')->willReturn($status);
        $vcs = $this->createStub(WorkdirVcs::class);
        $vcs->method('isPublished')->willReturn(true);

        return new ArchiveWorkdirs($workdirs, $issues, $runs, $statuses, $vcs, $paths);
    }
}

final class ArchivePathsForTest implements WorkdirPaths
{
    /** @var list<string> */
    public array $removed = [];

    #[Override]
    public function ensure(WorkspaceId $workspaceId, WorkdirId $workdirId): string
    {
        return $this->path($workspaceId, $workdirId);
    }

    #[Override]
    public function path(WorkspaceId $workspaceId, WorkdirId $workdirId): string
    {
        return 'var/workdirs/x';
    }

    #[Override]
    public function remove(WorkspaceId $workspaceId, WorkdirId $workdirId): void
    {
        $this->removed[] = $this->path($workspaceId, $workdirId);
    }

    #[Override]
    public function removeWithin(WorkspaceId $workspaceId, WorkdirId $workdirId, string $relative): void
    {
    }

    #[Override]
    public function removeWorkspace(WorkspaceId $workspaceId): void
    {
    }

    #[Override]
    public function size(WorkspaceId $workspaceId, WorkdirId $workdirId): int
    {
        return 100;
    }

    #[Override]
    public function exists(WorkspaceId $workspaceId, WorkdirId $workdirId): bool
    {
        return true;
    }
}
