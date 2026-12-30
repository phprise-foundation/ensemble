<?php

declare(strict_types=1);

namespace App\Domain\Contract\Kanban;

use App\Domain\Kanban\ConsoleHistoryCursor;
use App\Domain\Kanban\ConsoleHistoryEntry;
use App\Domain\Kanban\IssueComment;
use App\Domain\Kanban\IssueId;
use App\Domain\Tenancy\WorkspaceId;

interface IssueCommentRepository
{
    public function add(IssueComment $comment): void;

    /** @return list<IssueComment> */
    public function forIssue(WorkspaceId $workspaceId, IssueId $issueId): array;

    /** @return list<ConsoleHistoryEntry> */
    public function consoleLatest(WorkspaceId $workspaceId): array;

    /** @return list<ConsoleHistoryEntry> */
    public function consoleBefore(WorkspaceId $workspaceId, ConsoleHistoryCursor $cursor): array;

    /** @return list<ConsoleHistoryEntry> */
    public function consoleAfter(WorkspaceId $workspaceId, ConsoleHistoryCursor $cursor): array;

    public function hasConsoleAnchor(WorkspaceId $workspaceId, ConsoleHistoryCursor $cursor): bool;
}
