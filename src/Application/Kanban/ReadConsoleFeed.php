<?php

declare(strict_types=1);

namespace App\Application\Kanban;

use App\Application\Tenancy\WorkspaceGuard;
use App\Domain\Contract\Kanban\IssueCommentRepository;
use App\Domain\Kanban\AgentCommentFeed;
use App\Domain\Kanban\CommentCursor;
use App\Domain\Tenancy\User;
use App\Domain\Tenancy\WorkspaceId;

final readonly class ReadConsoleFeed
{
    public function __construct(
        private IssueCommentRepository $comments,
        private WorkspaceGuard $guard,
    ) {
    }

    public function execute(
        User $actor,
        WorkspaceId $workspaceId,
        ?CommentCursor $cursor,
    ): AgentCommentFeed {
        $this->guard->assertMember($actor, $workspaceId);

        return $cursor === null
            ? $this->comments->initialAgentFeed($workspaceId)
            : $this->comments->agentFeedAfter($workspaceId, $cursor);
    }
}
