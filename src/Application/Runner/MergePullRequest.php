<?php

declare(strict_types=1);

namespace App\Application\Runner;

use App\Application\Kanban\CommentIssue;
use App\Application\Kanban\MoveIssue;
use App\Application\Kanban\ReadIssue;
use App\Application\Tenancy\WorkspaceGuard;
use App\Domain\Contract\Kanban\IssueTypeRepository;
use App\Domain\Contract\Kanban\StatusRepository;
use App\Domain\Contract\Kanban\WorkdirRepository;
use App\Domain\Contract\Runner\RunRepository;
use App\Domain\Contract\Team\AgentRepository;
use App\Domain\Exception\ConflictException;
use App\Domain\Exception\ValidationException;
use App\Domain\Kanban\Issue;
use App\Domain\Kanban\IssueKey;
use App\Domain\Kanban\Status;
use App\Domain\Kanban\Workdir;
use App\Domain\Kanban\StatusType;
use App\Domain\Runner\CommitMessage;
use App\Domain\Team\AgentId;
use App\Domain\Tenancy\User;
use App\Domain\Tenancy\WorkspaceId;
use App\Domain\Vcs\MergeResult;
use App\Domain\Vcs\PullRequests;
use App\Domain\Vcs\PullRequestState;

final readonly class MergePullRequest
{
    public function __construct(
        private ReadIssue $readIssue,
        private RunRepository $runs,
        private WorkdirRepository $workdirs,
        private IssueTypeRepository $issueTypes,
        private StatusRepository $statuses,
        private MoveIssue $moveIssue,
        private CommentIssue $commentIssue,
        private PullRequests $pullRequests,
        private AgentRepository $agents,
        private WorkspaceGuard $guard,
    ) {
    }

    /** @return array{issue: Issue, merge: array{url: string, sha: ?string, message: string, branchDeleted: bool}} */
    public function execute(
        User $actor,
        WorkspaceId $workspaceId,
        IssueKey $key,
        string $method = 'merge',
    ): array {
        $this->guard->assertManager($actor, $workspaceId);
        $issue = $this->readIssue->execute($actor, $workspaceId, $key);
        if (! $issue->readyToMerge()) {
            throw new ValidationException('readyToMerge', 'The issue is not ready to merge.');
        }

        $workdirId = $issue->workdirId()
            ?? throw new ValidationException('workdir', 'The issue has no workdir.');
        $workdir = $this->workdirs->find($workspaceId, $workdirId)
            ?? throw new ValidationException('workdir', 'The issue workdir was not found.');
        if ($workdir->ownerIssueId()->value() !== $issue->id()->value()) {
            throw new ValidationException(
                'workdir',
                'This issue shares the work branch of its parent; merge the Story that owns the branch.',
            );
        }

        [$url, $implementerId] = $this->pullRequest($workspaceId, $issue, $workdir);
        $number = $this->pullRequestNumber($url);
        $state = $this->pullRequests->state($workdir, $url);
        if (! $state->ready()) {
            throw new ConflictException($this->stateFailure($state, $url));
        }
        $implementer = $this->agents->find($workspaceId, $implementerId);
        $implementerName = $implementer?->name() ?? 'agent';

        $target = $this->doneStatus($workspaceId, $issue);
        $this->moveIssue->assertCanMove($issue, $target);

        $branch = $workdir->branch()?->value() ?? '';
        $mergeTitle = $this->mergeCommitTitle($issue, $implementerName, $branch, $number);
        $mergeBody = implode("\n", [
            'Implemented by: ' . $implementerName,
            'Merged by: ' . $actor->login()->value(),
            'Issue: ' . $issue->key()->value(),
        ]);
        $merge = $this->pullRequests->merge($workdir, $number, $method, $mergeTitle, $mergeBody);
        if ($merge->isFailed()) {
            throw new ConflictException($this->mergeFailure($merge, $url));
        }

        $moved = $this->moveIssue->execute($actor, $workspaceId, $key, $target->id());
        $branchDeleted = false;
        $branchNote = '';
        if ($branch !== '') {
            $deletion = $this->pullRequests->deleteBranch($workdir, $branch);
            $branchDeleted = $deletion->ok;
            $branchNote = $deletion->ok
                ? ' The work branch was deleted.'
                : ' The branch could not be deleted: ' . $deletion->message;
        }

        $detail = $merge->sha() === null ? '' : ' (' . mb_substr($merge->sha(), 0, 12) . ')';
        $this->commentIssue->execute(
            $actor,
            $workspaceId,
            $key,
            'Merged pull request #' . $number . $detail . ' from ' . $implementerName . ' into the base branch.' . $branchNote,
        );

        return [
            'issue' => $moved,
            'merge' => [
                'url' => $url,
                'sha' => $merge->sha(),
                'message' => $merge->message(),
                'branchDeleted' => $branchDeleted,
            ],
        ];
    }

    /** @return array<string, mixed> */
    public function state(User $actor, WorkspaceId $workspaceId, IssueKey $key): array
    {
        $this->guard->assertManager($actor, $workspaceId);
        $issue = $this->readIssue->execute($actor, $workspaceId, $key);
        $workdirId = $issue->workdirId();
        $workdir = $workdirId === null ? null : $this->workdirs->find($workspaceId, $workdirId);
        if ($workdir === null) {
            return $this->stateResponse(false, null, null, 'The issue has no workdir.');
        }
        if ($workdir->ownerIssueId()->value() !== $issue->id()->value()) {
            return $this->stateResponse(false, null, null, 'This issue shares the work branch of its parent; merge the Story that owns the branch.');
        }
        if (! $issue->readyToMerge()) {
            return $this->stateResponse(false, null, null, 'The issue is not ready to merge.');
        }
        $url = $this->existingPullRequest($workspaceId, $issue);
        if ($url === null) {
            return $this->stateResponse(false, null, null, 'The pull request is not open yet.');
        }
        $state = $this->pullRequests->state($workdir, $url);

        return $this->stateResponse(true, $url, $state, '');
    }

    /** @return array<string, mixed> */
    private function stateResponse(bool $canMerge, ?string $url, ?PullRequestState $state, string $reason): array
    {
        $state ??= PullRequestState::unknown((string) $url, $reason === '' ? 'The pull request is not ready.' : $reason);

        return [
            'canMerge' => $canMerge,
            'url' => $url,
            'state' => $state->state(),
            'mergeable' => $state->mergeable(),
            'mergeStateStatus' => $state->mergeStateStatus(),
            'conflicts' => $state->conflicts(),
            'ready' => $canMerge && $state->ready(),
            'reason' => $reason !== '' ? $reason : $state->reason(),
        ];
    }

    private function existingPullRequest(WorkspaceId $workspaceId, Issue $issue): ?string
    {
        foreach (array_reverse($this->runs->forIssue($workspaceId, $issue->id())) as $run) {
            $url = $run->pullRequestUrl();
            if ($url !== null) {
                return $url;
            }
        }

        return null;
    }

    private function stateFailure(PullRequestState $state, string $url): string
    {
        $reason = rtrim($state->reason(), " \t\n\r.") . '.';
        if ($state->conflicts()) {
            return $reason . ' Resolve them at ' . $url . ' and try again.';
        }

        return $reason . ' Pull request: ' . $url;
    }

    private function mergeFailure(MergeResult $merge, string $url): string
    {
        $message = $merge->message();
        $message = rtrim($message, " \t\n\r.") . '.';
        if (str_contains($message, '(405)')) {
            return $message . ' GitHub reports the pull request is not mergeable; it usually has conflicts with the base branch. Resolve them at '
                . $url . ' and try again.';
        }

        return $message . ' Pull request: ' . $url;
    }

    private function mergeCommitTitle(Issue $issue, string $implementerName, string $branch, int $number): string
    {
        return mb_substr(
            CommitMessage::typeForBranch($branch) . '(' . $implementerName . '/' . $issue->key()->value() . '): ' . $issue->summary() . ' (#' . $number . ')',
            0,
            240,
        );
    }

    /** @return array{0: string, 1: AgentId} */
    private function pullRequest(WorkspaceId $workspaceId, Issue $issue, Workdir $workdir): array
    {
        $latest = null;
        foreach (array_reverse($this->runs->forIssue($workspaceId, $issue->id())) as $run) {
            $latest ??= $run;
            $url = $run->pullRequestUrl();
            if ($url !== null) {
                return [$url, $run->agentId()];
            }
        }
        $branch = $workdir->branch()?->value() ?? '';
        $message = CommitMessage::system(
            CommitMessage::typeForBranch($branch) . '(' . $issue->key()->value() . '): ' . $issue->summary(),
        );
        $opened = $this->pullRequests->open($workdir, $issue, $message);
        if ($opened->url() === null) {
            throw new ValidationException(
                'pullRequest',
                $opened->message() === '' ? 'The pull request could not be opened.' : $opened->message(),
            );
        }
        if ($latest === null) {
            throw new ValidationException('pullRequest', 'The issue has no run to attribute the pull request.');
        }

        return [$opened->url(), $latest->agentId()];
    }

    private function pullRequestNumber(string $url): int
    {
        if (preg_match('#/pull/(\d+)(?:\D|$)#', $url, $matches) !== 1) {
            throw new ValidationException('pullRequest', 'The pull request URL has no number.');
        }

        return (int) $matches[1];
    }

    private function doneStatus(WorkspaceId $workspaceId, Issue $issue): Status
    {
        $issueType = $this->issueTypes->find($workspaceId, $issue->issueTypeId()) ?? throw new ValidationException('issue', 'The issue type was not found.');
        $finals = array_values(array_filter(
            $this->statuses->forWorkflow($workspaceId, $issueType->workflowId()),
            static fn(Status $status): bool => $status->type() === StatusType::Final
                && ! str_contains(mb_strtolower($status->name()), 'cancel'),
        ));
        if ($finals === []) {
            throw new ValidationException('status', 'The issue type has no final status.');
        }

        foreach ($finals as $status) {
            $name = mb_strtolower($status->name());
            if (str_contains($name, 'done') || str_contains($name, 'conclu')) {
                return $status;
            }
        }

        return $finals[0];
    }
}
