<?php

declare(strict_types=1);

namespace App\Application\Runner;

use App\Domain\Contract\Kanban\IssueCommentRepository;
use App\Domain\Contract\Kanban\IssueEventRepository;
use App\Domain\Contract\Kanban\IssueRepository;
use App\Domain\Contract\Team\AgentRepository;
use App\Domain\Contract\Team\RoleRepository;
use App\Domain\Kanban\Issue;
use App\Domain\Kanban\IssueComment;
use App\Domain\Kanban\IssueCommentId;
use App\Domain\Kanban\IssueEvent;
use App\Domain\Kanban\IssueEventId;
use App\Domain\Kanban\IssueEventType;
use App\Domain\Kanban\Status;
use App\Domain\Runner\ExecutionFailureKind;
use App\Domain\Team\Agent;
use App\Domain\Team\AgentId;
use App\Domain\Team\Role;
use App\Domain\Tenancy\WorkspaceId;
use DateTimeImmutable;

final readonly class ReportStage
{
    public function __construct(
        private IssueRepository $issues,
        private IssueCommentRepository $comments,
        private IssueEventRepository $events,
        private AgentRepository $agents,
        private RoleRepository $roles,
    ) {
    }

    public function feedback(Issue $issue, int $limit = 3, int $bytes = 2400): string
    {
        $comments = $this->comments->forIssue($issue->workspaceId(), $issue->id());
        usort(
            $comments,
            static fn(IssueComment $left, IssueComment $right): int => $right->createdAt() <=> $left->createdAt(),
        );
        $lines = [];
        foreach (array_slice($comments, 0, $limit) as $comment) {
            $lines[] = $comment->author() . ': ' . $comment->body();
        }

        return mb_substr(implode("\n", $lines), 0, $bytes);
    }

    public function failed(Issue $issue, string $summary, string $detail): void
    {
        $unblocker = $this->unblockerOf($issue->workspaceId());
        $issue->block(true, $summary);
        if ($unblocker !== null) {
            $issue->assign($unblocker);
        }
        $this->issues->update($issue);

        $mention = $unblocker === null ? '' : "\n@" . $this->agentName($issue->workspaceId(), $unblocker) . ' please unblock.';
        $body = mb_substr('Run failed: ' . $summary . ($detail === '' ? '' : "\n" . $detail), 0, 900) . $mention;
        $this->comment($issue, $body, 'Run failed: ' . $summary);
    }

    public function executionFailed(
        Issue $issue,
        Agent $agent,
        Status $status,
        ExecutionFailureKind $kind,
        int $failures,
        int $limit,
        string $modelUsed,
        ?string $nextModel,
    ): void {
        $unblocker = $this->unblockerOf($issue->workspaceId());
        $locked = $failures >= $limit;
        $reason = sprintf(
            'execution %s failed (%s, attempt %d/%d)%s',
            $status->name(),
            $kind->value,
            $failures,
            $limit,
            $locked ? '; agent locked for this issue/status today' : '',
        );
        $issue->block(true, $reason);
        if ($unblocker !== null) {
            $issue->assign($unblocker);
        }
        $this->issues->update($issue);

        $mention = $unblocker === null ? '' : "\n@" . $this->agentName($issue->workspaceId(), $unblocker) . ' please unblock.';
        $detail = sprintf(
            'Agent: %s. Model: %s. Failure: %s. Next model: %s.',
            $agent->name(),
            $modelUsed,
            $kind->value,
            $nextModel ?? 'none (locked until next UTC day)',
        );
        $body = mb_substr('Run failed: ' . $reason . "\n" . $detail, 0, 900) . $mention;
        $this->comment($issue, $body, 'Run failed: ' . $reason);
    }

    public function rejectionCreated(Issue $issue, Issue $child, Agent $agent): void
    {
        $this->agentComment(
            $issue,
            $agent,
            '**' . $agent->name() . ' (Quality Assurance):** Rejection opened fix subtask ' . $child->key()->value() . ' — ' . $child->summary(),
        );
    }

    public function unblocked(Issue $issue, Agent $agent, Role $role, string $reason): void
    {
        $at = new DateTimeImmutable();
        $issue->block(false);
        $issue->touch($at);
        $this->issues->update($issue);
        $guidance = trim($reason) === '' ? 'Issue unblocked.' : $reason;
        $this->agentComment($issue, $agent, mb_substr('**' . $agent->name() . ' (' . $role->name() . '):** ' . $guidance, 0, 1023));
    }

    public function quotaExceeded(Issue $issue, Agent $agent, Status $status): void
    {
        $unblocker = $this->unblockerOf($issue->workspaceId());
        $issue->block(true);
        if ($unblocker !== null) {
            $issue->assign($unblocker);
        }
        $this->issues->update($issue);

        $mention = $unblocker === null ? '' : "\n@" . $this->agentName($issue->workspaceId(), $unblocker) . ' please unblock.';
        $body = mb_substr(
            'Run safety quota reached for the "' . $status->name() . '" stage while ' . $agent->name() . ' was working.'
            . "\nThe run was stopped to protect the workspace. Next agent: review what drove the token usage and try a different approach before unblocking."
            . $mention,
            0,
            1023,
        );
        $this->comment($issue, $body, 'Run safety quota reached');
    }

    public function agentDescription(Issue $issue, Agent $agent, string $body): void
    {
        $trimmed = trim($body);
        if ($trimmed === '') {
            return;
        }

        $issue->describe(mb_substr($trimmed, 0, 4095));
        $this->issues->update($issue);
        $this->events->add(new IssueEvent(
            IssueEventId::generate(),
            $issue->workspaceId(),
            $issue->id(),
            IssueEventType::Description,
            null,
            null,
            $agent->name(),
            'Description updated by ' . $agent->name(),
        ));
    }

    public function agentComment(Issue $issue, Agent $agent, string $body): void
    {
        $trimmed = trim($body);
        if ($trimmed === '') {
            return;
        }

        $this->comments->add(new IssueComment(
            IssueCommentId::generate(),
            $issue->workspaceId(),
            $issue->id(),
            $agent->name(),
            mb_substr($trimmed, 0, 1023),
        ));
        $this->events->add(new IssueEvent(
            IssueEventId::generate(),
            $issue->workspaceId(),
            $issue->id(),
            IssueEventType::Comment,
            null,
            null,
            $agent->name(),
            mb_substr($trimmed, 0, 140),
        ));
    }

    public function readyToMerge(Issue $issue, string $branch): void
    {
        $this->markReady(
            $issue,
            'QA passed on ' . $branch . '. Ready to merge; the branch stays until the merge.',
            'QA passed',
        );
    }

    public function reviewApproved(Issue $issue, string $branch): void
    {
        $this->markReady(
            $issue,
            'Review approved on ' . $branch . '. Ready to merge; the branch stays until the merge.',
            'Review approved',
        );
    }

    private function markReady(Issue $issue, string $body, string $summary): void
    {
        $issue->markReadyToMerge();
        $mergeAgent = $this->mergeAgentOf($issue->workspaceId());
        if ($mergeAgent !== null) {
            $issue->assign($mergeAgent);
        }
        $this->issues->update($issue);
        $this->comment($issue, $body, $summary);
    }

    private function comment(Issue $issue, string $body, string $summary): void
    {
        $this->comments->add(new IssueComment(
            IssueCommentId::generate(),
            $issue->workspaceId(),
            $issue->id(),
            'runner',
            mb_substr($body, 0, 1023),
        ));
        $this->events->add(new IssueEvent(
            IssueEventId::generate(),
            $issue->workspaceId(),
            $issue->id(),
            IssueEventType::Comment,
            null,
            null,
            'runner',
            mb_substr($summary, 0, 140),
        ));
    }

    private function mergeAgentOf(WorkspaceId $workspaceId): ?string
    {
        foreach ($this->agents->forWorkspace($workspaceId) as $agent) {
            if (! $agent->active()) {
                continue;
            }

            foreach ($agent->roleIds()->all() as $roleId) {
                $role = $this->roles->find($workspaceId, $roleId);
                if ($role !== null && $role->merge()) {
                    return $agent->id()->value();
                }
            }
        }

        return null;
    }

    private function unblockerOf(WorkspaceId $workspaceId): ?string
    {
        foreach ($this->agents->forWorkspace($workspaceId) as $agent) {
            if (! $agent->active()) {
                continue;
            }

            foreach ($agent->roleIds()->all() as $roleId) {
                $role = $this->roles->find($workspaceId, $roleId);
                if ($role !== null && $role->unblock()) {
                    return $agent->id()->value();
                }
            }
        }

        return null;
    }

    private function agentName(WorkspaceId $workspaceId, string $agentId): string
    {
        $agent = $this->agents->find($workspaceId, new AgentId($agentId));

        return $agent?->name() ?? 'the team';
    }
}
