<?php

declare(strict_types=1);

namespace App\Domain\Contract\Kanban;

use App\Domain\Kanban\AgentCommentFeed;
use App\Domain\Kanban\CommentCursor;
use App\Domain\Kanban\IssueComment;
use App\Domain\Kanban\IssueId;
use App\Domain\Tenancy\WorkspaceId;

interface IssueCommentRepository
{
    public function add(IssueComment $comment): void;

    /** @return list<IssueComment> */
    public function forIssue(WorkspaceId $workspaceId, IssueId $issueId): array;

    public function initialAgentFeed(WorkspaceId $workspaceId): AgentCommentFeed;

    public function agentFeedAfter(WorkspaceId $workspaceId, CommentCursor $cursor): AgentCommentFeed;
}
