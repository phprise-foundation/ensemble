<?php

declare(strict_types=1);

namespace App\Application\Runner;

use App\Domain\Contract\Kanban\IssueRepository;
use App\Domain\Contract\Kanban\StatusRepository;
use App\Application\Kanban\CreateChildIssue;
use App\Application\Kanban\ReclaimDependencies;
use App\Domain\Contract\Kanban\IssueTypeRepository;
use App\Domain\Contract\Kanban\StorageUsage;
use App\Domain\Contract\Kanban\WorkdirRepository;
use App\Domain\Contract\Runner\RunRepository;
use App\Domain\Contract\Runner\RunUsageRepository;
use App\Domain\Contract\Runner\StageFailureRepository;
use App\Domain\Contract\Runner\TextStyler;
use App\Domain\Contract\Team\AgentRepository;
use App\Domain\Contract\Team\RoleRepository;
use App\Domain\Contract\Tenancy\WorkspaceRepository;
use App\Application\Kanban\WipGuard;
use App\Domain\Kanban\Issue;
use App\Domain\Kanban\IssueId;
use App\Domain\Kanban\Status;
use App\Domain\Kanban\StatusId;
use App\Domain\Kanban\StatusType;
use App\Domain\Kanban\Workdir;
use App\Domain\Kanban\WorkdirKind;
use App\Domain\Kanban\WorkdirState;
use App\Domain\Runner\AgentExecutor;
use App\Domain\Runner\AgentOutcome;
use App\Domain\Runner\AgentOutcomeType;
use App\Domain\Runner\AgentRunContext;
use App\Domain\Runner\DeliveryPolicy;
use App\Domain\Runner\ExecutionFailureKind;
use App\Domain\Model\ModelCatalog;
use App\Domain\Model\ModelDefinition;
use App\Domain\Model\ModelId;
use App\Domain\Runner\Outcome;
use App\Domain\Runner\Run;
use App\Domain\Runner\RunId;
use App\Domain\Runner\RunState;
use App\Domain\Runner\RunUsage;
use App\Domain\Runner\RunUsageId;
use App\Domain\Runner\WorkdirPaths;
use App\Domain\Runner\WorkdirVcs;
use App\Domain\Team\Agent;
use App\Domain\Team\Profile;
use App\Domain\Team\AgentId;
use App\Domain\Team\Role;
use App\Domain\Team\RoleCapabilities;
use App\Domain\Tenancy\PlanLimits;
use App\Domain\Tenancy\WorkspaceId;
use App\Domain\Contract\Vcs\GitRepositories;
use App\Domain\Vcs\BaseBranch;
use App\Domain\Vcs\BranchName;
use App\Domain\Vcs\PrivacyMode;
use App\Domain\Vcs\PullRequests;
use DateTimeImmutable;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

final readonly class ExecuteSweep
{
    private const LEASE_SECONDS = 1800;

    private const MAX_EXECUTION_FAILURES = 3;

    private const MAX_ESCALATIONS = 2;

    private const EXPECTED_RUN_COST_MICROS = 50_000;

    public function __construct(
        private WorkspaceRepository $workspaces,
        private AgentRepository $agents,
        private StatusRepository $statuses,
        private IssueRepository $issues,
        private WorkdirRepository $workdirs,
        private GitRepositories $repositories,
        private WorkdirVcs $vcs,
        private RunRepository $runs,
        private StageFailureRepository $stageFailures,
        private WorkdirPaths $paths,
        private StorageUsage $storage,
        private AgentExecutor $executor,
        private PromptComposer $prompts,
        private AdvanceIssue $advance,
        private PullRequests $pullRequests,
        private RoleRepository $roles,
        private ReportStage $report,
        private ReadAgentOutcome $outcomes,
        private ModelCatalog $catalog,
        private RunUsageRepository $usageLedger,
        private ResolveProfile $profiles,
        private TextStyler $styler,
        private ?IssueTypeRepository $issueTypes = null,
        private ?CreateChildIssue $childIssues = null,
        private ?ReclaimDependencies $reclaim = null,
        private ?WipGuard $wip = null,
    ) {
    }

    public function execute(): void
    {
        $now = new DateTimeImmutable();
        $this->reclaimExpired($now);
        $requested = $this->runRequested($now);

        foreach ($this->workspaces->all() as $workspace) {
            $reclaimed = $this->reclaim?->execute($workspace->id()) ?? 0;
            if ($reclaimed > 0) {
                error_log('reclaimed ' . $reclaimed . ' dependency directories');
            }
            $this->sweepWorkspace($workspace->id(), $now, $requested);
            $this->advanceWaitingParents($workspace->id());
        }
    }

    /** @param list<string> $requestedIssues */
    private function sweepWorkspace(WorkspaceId $workspaceId, DateTimeImmutable $now, array $requestedIssues): void
    {
        if (! $this->hasBalance($workspaceId, $now)) {
            return;
        }
        $issues = $this->issues->forWorkspaceByPriority($workspaceId);
        foreach ($issues as $issue) {
            if ($issue->pendingStatusId() !== null) {
                $this->advance->retry($issue);
            }
        }
        foreach ($issues as $issue) {
            if ($issue->archived() || $issue->readyToMerge() || $issue->pendingStatusId() !== null || in_array($issue->id()->value(), $requestedIssues, true)) {
                continue;
            }
            if ($issue->blocked()) {
                $this->runUnblocker($workspaceId, $issue, $now);
                continue;
            }

            $status = $this->statuses->find($workspaceId, $issue->statusId());
            if ($status === null || $status->roleIds()->isEmpty()) {
                continue;
            }
            if ($status->type() !== StatusType::Transitional
                && $this->wip !== null
                && $this->wip->blocksEntry($workspaceId, $status->workflowId(), $issue->parentKey()?->value())
            ) {
                continue;
            }

            $roles = $this->stageRoles($workspaceId, $status);
            if ($roles === []) {
                continue;
            }

            $agent = $this->actorFor($workspaceId, $issue, $status, $now);
            if ($agent === null) {
                continue;
            }

            $this->runIssue(
                $workspaceId,
                $agent,
                $issue,
                $status,
                RoleCapabilities::fromRoles($roles),
                $now,
            );
        }
    }

    /** @return list<Role> */
    private function stageRoles(WorkspaceId $workspaceId, Status $status): array
    {
        $roles = [];
        foreach ($status->roleIds()->all() as $roleId) {
            $role = $this->roles->find($workspaceId, $roleId);
            if ($role !== null) {
                $roles[] = $role;
            }
        }

        return $roles;
    }

    private function actorFor(WorkspaceId $workspaceId, Issue $issue, Status $status, DateTimeImmutable $now): ?Agent
    {
        $roles = $this->stageRoles($workspaceId, $status);
        $preferred = $this->preferredCapability($roles);
        foreach ($this->stageFailures->forIssue($workspaceId, $issue->id(), $now) as $failure) {
            if ($failure->statusId()->value() !== $status->id()->value() || $failure->count() >= self::MAX_EXECUTION_FAILURES) {
                continue;
            }
            $failedAgent = $this->agents->find($workspaceId, $failure->agentId());
            if ($failedAgent === null || ! $this->canAct($failedAgent, $status, $roles, $preferred, $issue, $now)) {
                continue;
            }
            if ($issue->assigneeId() !== $failedAgent->id()->value()) {
                $issue->assign($failedAgent->id()->value());
                $this->issues->update($issue);
            }

            return $failedAgent;
        }
        $assigneeId = $issue->assigneeId();
        if ($assigneeId !== null) {
            $assigned = $this->agents->find($workspaceId, new AgentId($assigneeId));
            if ($assigned !== null && $this->canAct($assigned, $status, $roles, $preferred, $issue, $now)) {
                return $assigned;
            }
        }

        foreach ($this->agents->forWorkspace($workspaceId) as $agent) {
            if (! $this->canAct($agent, $status, $roles, $preferred, $issue, $now)) {
                continue;
            }

            if ($issue->assigneeId() !== $agent->id()->value()) {
                $issue->assign($agent->id()->value());
                $this->issues->update($issue);
            }

            return $agent;
        }

        return null;
    }

    /** @param list<Role> $roles */
    private function canAct(Agent $agent, Status $status, array $roles, ?string $preferred, Issue $issue, DateTimeImmutable $now): bool
    {
        return $agent->active()
            && $this->isStageActor($agent, $status, $roles, $preferred)
            && $this->isFree($agent)
            && ! $this->executionLocked($agent, $issue, $status, $now)
            && ! $this->quotaExhausted($agent, $issue, $status, $now);
    }

    private function runUnblocker(WorkspaceId $workspaceId, Issue $issue, DateTimeImmutable $now): void
    {
        $status = $this->statuses->find($workspaceId, $issue->statusId());
        if ($status === null) {
            return;
        }
        $agent = $this->unblockerFor($workspaceId, $issue, $status, $now);
        if ($agent === null) {
            return;
        }
        $role = $this->unblockRoleFor($agent);
        if ($role === null) {
            return;
        }
        if ($issue->assigneeId() !== $agent->id()->value()) {
            $issue->assign($agent->id()->value());
            $this->issues->update($issue);
        }
        $this->runIssue($workspaceId, $agent, $issue, $status, RoleCapabilities::unblocking(), $now, true, $role);
    }

    private function unblockerFor(WorkspaceId $workspaceId, Issue $issue, Status $status, DateTimeImmutable $now): ?Agent
    {
        $assigneeId = $issue->assigneeId();
        if ($assigneeId !== null) {
            $assigned = $this->agents->find($workspaceId, new AgentId($assigneeId));
            if ($assigned !== null && $this->canUnblock($assigned, $issue, $status, $now)) {
                return $assigned;
            }
        }
        foreach ($this->agents->forWorkspace($workspaceId) as $agent) {
            if ($this->canUnblock($agent, $issue, $status, $now)) {
                return $agent;
            }
        }

        return null;
    }

    private function canUnblock(Agent $agent, Issue $issue, Status $status, DateTimeImmutable $now): bool
    {
        return $agent->active()
            && $this->unblockRoleFor($agent) !== null
            && $this->isFree($agent)
            && ! $this->quotaExhausted($agent, $issue, $status, $now);
    }

    private function unblockRoleFor(Agent $agent): ?Role
    {
        foreach ($agent->roleIds()->all() as $roleId) {
            $role = $this->roles->find($agent->workspaceId(), $roleId);
            if ($role !== null && $role->unblock()) {
                return $role;
            }
        }

        return null;
    }

    /** @param list<Role> $roles */
    private function preferredCapability(array $roles): ?string
    {
        foreach ($roles as $role) {
            if ($role->review()) {
                return 'review';
            }
        }
        foreach ($roles as $role) {
            if ($role->test()) {
                return 'test';
            }
        }
        foreach ($roles as $role) {
            if ($role->implement()) {
                return 'implement';
            }
        }

        return null;
    }

    /** @param list<Role> $roles */
    private function isStageActor(Agent $agent, Status $status, array $roles, ?string $preferred): bool
    {
        if (! $this->hasStageRole($agent, $status)) {
            return false;
        }
        if ($preferred === null) {
            return true;
        }
        foreach ($roles as $role) {
            if (! $agent->roleIds()->contains($role->id())) {
                continue;
            }
            $matches = match ($preferred) {
                'review' => $role->review(),
                'test' => $role->test(),
                'implement' => $role->implement(),
                default => false,
            };
            if ($matches) {
                return true;
            }
        }

        return false;
    }

    private function isFree(Agent $agent): bool
    {
        return $this->runs->activeForAgent($agent->workspaceId(), $agent->id()) === null;
    }

    private function hasStageRole(Agent $agent, Status $status): bool
    {
        foreach ($agent->roleIds()->all() as $roleId) {
            if ($status->roleIds()->contains($roleId)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    private function runRequested(DateTimeImmutable $now): array
    {
        $processed = [];
        foreach ($this->runs->requested() as $run) {
            $processed[] = $run->issueId()->value();
            $this->executeRequested($run, $now);
        }

        return array_values(array_unique($processed));
    }

    private function executeRequested(Run $run, DateTimeImmutable $now): void
    {
        $agent = $this->agents->find($run->workspaceId(), $run->agentId());
        $issue = $this->issues->findById($run->workspaceId(), $run->issueId());
        if ($agent === null || $issue === null || ! $agent->active()) {
            $this->finishRequested($run, 'the requested run is no longer available', $now);

            return;
        }

        if ($issue->archived()) {
            $this->finishRequested($run, 'the issue is archived', $now);

            return;
        }

        if ($issue->blocked()) {
            $this->finishRequested($run, 'the issue is blocked', $now);

            return;
        }

        if ($issue->readyToMerge()) {
            $this->finishRequested($run, 'the issue is ready to merge', $now);

            return;
        }

        $active = $this->runs->activeForAgent($run->workspaceId(), $agent->id());
        if ($active !== null && $active->id()->value() !== $run->id()->value()) {
            return;
        }

        $status = $this->statuses->find($run->workspaceId(), $issue->statusId());
        if ($status === null) {
            $this->finishRequested($run, 'the issue has no status', $now);

            return;
        }

        $roles = $this->stageRoles($run->workspaceId(), $status);
        if ($roles === []) {
            $this->finishRequested($run, 'the stage has no role with capabilities', $now);

            return;
        }
        if (! $run->unblocking() && $this->executionLocked($agent, $issue, $status, $now)) {
            $this->finishRequested($run, 'the agent is locked for this issue/status today', $now);

            return;
        }

        $limit = $this->limitReason($agent, $now, $issue, $status);
        if ($limit !== null) {
            $this->finishRequested($run, $limit, $now);

            return;
        }

        $workdir = $this->workdirFor($issue);
        if ($workdir === null) {
            $this->finishRequested($run, 'the issue has no workdir', $now);

            return;
        }
        if ($this->storage->usedBytes($run->workspaceId()) >= $this->storageLimit($run->workspaceId())) {
            $this->finishRequested($run, 'workspace storage quota exceeded', $now);

            return;
        }

        $this->freezePrivacy($workdir);
        $reason = $this->prepare($workdir);
        if ($reason !== null) {
            $this->finishRequested($run, $reason, $now);

            return;
        }

        $this->executeRun(
            $run->workspaceId(),
            $agent,
            $issue,
            $status,
            $roles,
            RoleCapabilities::fromRoles($roles),
            $now,
            $run->attempt(),
            $run,
        );
    }

    private function finishRequested(Run $run, string $reason, DateTimeImmutable $now): void
    {
        $run->skip($reason, $now);
        $this->runs->update($run);
    }

    private function runIssue(
        WorkspaceId $workspaceId,
        Agent $agent,
        Issue $issue,
        Status $status,
        RoleCapabilities $capabilities,
        DateTimeImmutable $now,
        bool $unblocking = false,
        ?Role $unblockRole = null,
    ): void {
        if ($this->runs->activeForIssue($issue->id()) !== null) {
            return;
        }

        $latest = $this->runs->latestFor($agent->id(), $issue->id());
        $attempt = $unblocking ? 1 : $this->failuresToday($agent, $issue, $status, $now) + 1;
        if (! $unblocking && $this->executionLocked($agent, $issue, $status, $now)) {
            return;
        }
        if ($latest instanceof Run && $latest->createdAt() >= $issue->enteredAt()) {
            if (! $unblocking && ! $latest->unblocking() && $latest->state() === RunState::Succeeded) {
                if (! $capabilities->review()
                    && ! $capabilities->test()
                    && $latest->finishedAt() !== null
                    && $latest->finishedAt() > $issue->updatedAt()
                ) {
                    $finishedBy = $this->agents->find($workspaceId, $latest->agentId());
                    if ($finishedBy !== null) {
                        $this->advance->afterRun($finishedBy, $issue, null);
                    }
                }

                return;
            }
        }

        $limit = $this->limitReason($agent, $now, $issue, $status);
        if ($limit !== null) {
            $this->skip($workspaceId, $agent, $issue, $limit, $latest, $now);

            return;
        }

        $workdir = $this->workdirFor($issue);
        if ($workdir === null) {
            $this->skip($workspaceId, $agent, $issue, 'the issue has no workdir', $latest, $now);

            return;
        }
        if (! $unblocking && $this->storage->usedBytes($workspaceId) >= $this->storageLimit($workspaceId)) {
            $this->skip($workspaceId, $agent, $issue, 'workspace storage quota exceeded', $latest, $now);

            return;
        }

        $this->freezePrivacy($workdir);
        $reason = $unblocking ? null : $this->prepare($workdir);
        if ($reason !== null) {
            $this->skip($workspaceId, $agent, $issue, $reason, $latest, $now);

            return;
        }

        $roles = $unblocking && $unblockRole !== null ? [$unblockRole] : $this->stageRoles($workspaceId, $status);
        $this->executeRun($workspaceId, $agent, $issue, $status, $roles, $capabilities, $now, $attempt, null, $unblocking);
    }

    private function skip(
        WorkspaceId $workspaceId,
        Agent $agent,
        Issue $issue,
        string $reason,
        ?Run $latest,
        DateTimeImmutable $now,
    ): void {
        if (
            $latest instanceof Run
            && $latest->createdAt() >= $issue->enteredAt()
            && $latest->state() === RunState::Skipped
            && $latest->reason() === $reason
        ) {
            return;
        }

        $run = new Run(RunId::generate(), $workspaceId, $agent->id(), $issue->id());
        $run->skip($reason, $now);
        $this->runs->add($run);
    }

    /** Null means the workdir is ready; otherwise the reason to show on the skip run. */
    private function prepare(Workdir $workdir): ?string
    {
        return match ($workdir->state()) {
            WorkdirState::Bound => null,
            WorkdirState::Pending => $this->preparePending($workdir),
            WorkdirState::Conflict => 'the issue workdir is in conflict',
            WorkdirState::Scratch => 'the issue workdir is not bound yet (scratch)',
        };
    }

    private function preparePending(Workdir $workdir): ?string
    {
        $path = $this->paths->ensure($workdir->workspaceId(), $workdir->id());
        $prepared = $this->vcs->prepare($workdir, $path);
        if ($prepared->ok) {
            $workdir->markBound();
            $this->workdirs->update($workdir);

            return null;
        }

        $workdir->markConflict();
        $this->workdirs->update($workdir);

        return 'workdir preparation failed: ' . $prepared->message;
    }

    /** @return list<string> */
    private function childTypeKeys(WorkspaceId $workspaceId, Issue $issue, Status $status): array
    {
        if ($this->issueTypes === null) {
            return [];
        }
        if ($status->childIssueTypeId() !== null) {
            $configured = $this->issueTypes->find($workspaceId, $status->childIssueTypeId());

            return $configured === null ? [] : [$configured->key()->value()];
        }
        $type = $this->issueTypes->find($workspaceId, $issue->issueTypeId());
        if ($type === null) {
            return [];
        }
        $level = $type->level()->value() + 1;
        $keys = [];
        foreach ($this->issueTypes->forWorkspace($workspaceId) as $candidate) {
            if ($candidate->level()->value() === $level) {
                $keys[] = $candidate->key()->value();
            }
        }

        return $keys;
    }

    private function createChildren(Issue $issue, Agent $agent, string $path): int
    {
        if (! is_file($path) || $this->childIssues === null) {
            return 0;
        }
        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return 0;
        }
        $created = 0;
        foreach ($lines as $line) {
            /** @var mixed $entry */
            $entry = json_decode($line, true);
            if (! is_array($entry) || ! isset($entry['type'], $entry['summary']) || ! is_string($entry['type']) || ! is_string($entry['summary'])) {
                throw new \InvalidArgumentException('invalid child issue entry');
            }
            /** @var array<string, mixed> $fields */
            $fields = isset($entry['fields']) && is_array($entry['fields']) ? $entry['fields'] : [];
            $assignee = isset($entry['assignee']) && is_string($entry['assignee']) && $entry['assignee'] !== '' ? $entry['assignee'] : null;
            $this->childIssues->execute(
                $issue,
                $entry['type'],
                $entry['summary'],
                isset($entry['description']) && is_string($entry['description']) ? $entry['description'] : '',
                $assignee,
                $fields,
                $agent->name(),
            );
            $created++;
        }

        return $created;
    }

    private function childrenPath(Run $run): string
    {
        $directory = sys_get_temp_dir() . '/ensemble-children';
        if (! is_dir($directory)) {
            @mkdir($directory, 0775, true);
        }
        $path = $directory . '/' . $run->id()->value() . '.jsonl';
        @unlink($path);

        return $path;
    }

    private function freezePrivacy(Workdir $workdir): void
    {
        $repositoryId = $workdir->repositoryId();
        if ($workdir->privacyMode() !== null || $workdir->kind() !== WorkdirKind::Repository || $repositoryId === null) {
            return;
        }
        $repository = $this->repositories->find($workdir->workspaceId(), $repositoryId);
        $mode = $repository?->privacyMode() ?? PrivacyMode::Default;
        $workdir->freezePrivacyMode($mode, $this->frozenBranch($workdir, $mode));
        $this->workdirs->update($workdir);
    }

    private function frozenBranch(Workdir $workdir, PrivacyMode $privacyMode): BaseBranch
    {
        $root = $this->issues->findById($workdir->workspaceId(), $workdir->ownerIssueId())
            ?? throw new RuntimeException('The workdir owner issue vanished.');
        $type = $this->issueTypes?->find($workdir->workspaceId(), $root->issueTypeId())
            ?? throw new RuntimeException('The workdir owner issue type vanished.');

        return new BaseBranch(BranchName::forIssueInMode($root, $type, $privacyMode)->value());
    }

    private function workdirFor(Issue $issue): ?Workdir
    {
        return $issue->workdirId() === null
            ? null
            : $this->workdirs->find($issue->workspaceId(), $issue->workdirId());
    }

    /** @param list<Role> $roles */
    private function executeRun(
        WorkspaceId $workspaceId,
        Agent $agent,
        Issue $issue,
        Status $status,
        array $roles,
        RoleCapabilities $capabilities,
        DateTimeImmutable $now,
        int $attempt,
        ?Run $requested = null,
        bool $unblocking = false,
    ): void {
        $escalationLevel = $unblocking ? 0 : min($this->failuresToday($agent, $issue, $status, $now), self::MAX_ESCALATIONS);
        $definition = $this->selectedModel($agent, $issue, $status, $now);
        if ($definition === null) {
            $this->report->quotaExceeded($issue, $agent, $status);
            if ($requested !== null) {
                $this->finishRequested($requested, 'the safety quota for this stage is exhausted', $now);
            }

            return;
        }
        $internal = $definition->internal();
        $factor = $internal->budgetFactor();
        $quota = $internal->runBudgetMicros();
        $spent = $this->usageLedger->actualCostFor(
            $agent->id(),
            $issue->id(),
            $status->id(),
            $definition->id(),
            $issue->quotaResetEpoch(),
            $this->dayStart($now),
        );
        $remainingQuota = max(0, $quota - $spent);
        if ($remainingQuota <= 0) {
            $this->report->quotaExceeded($issue, $agent, $status);
            if ($requested !== null) {
                $this->finishRequested($requested, 'the safety quota for this stage is exhausted', $now);
            }

            return;
        }
        $available = $this->availableRetail($agent, $now, $requested);
        $reserve = $available === null ? null : min($available, $this->runReserve($factor));
        $budget = $this->runBudget($agent, $now, $factor, $available, $remainingQuota);
        $quotaBound = $budget === $remainingQuota;
        if ($budget <= 0) {
            if ($requested !== null) {
                $this->finishRequested($requested, 'the workspace balance is exhausted', $now);
            }

            return;
        }
        $workdir = $this->workdirFor($issue) ?? throw new RuntimeException('The bound workdir vanished.');
        $role = $this->promptRole($agent, $roles);
        $capabilities = $unblocking ? RoleCapabilities::unblocking() : $this->roleCapabilities($agent, $role, $roles);
        $childTypes = $this->childTypeKeys($workspaceId, $issue, $status);
        $prompt = $this->prompts->compose($workspaceId, $agent, $issue, $status, $role, $capabilities, $childTypes, $this->report->feedback($issue), $unblocking);
        $profile = $this->profiles->execute($workspaceId, $agent->profileId());
        $profilePath = $this->profileFile($agent, $profile);
        $run = $requested ?? new Run(
            RunId::generate(),
            $workspaceId,
            $agent->id(),
            $issue->id(),
            attempt: $attempt,
            unblocking: $unblocking,
        );
        $run->attachQuotaEpoch($issue->quotaResetEpoch());
        $run->attachModel($escalationLevel, $definition->id()->value());
        $workdirPath = $this->paths->ensure($workspaceId, $workdir->id());
        $outcomePath = $this->outcomePath($run);
        $commentPath = $this->commentPath($run);
        $descriptionPath = $this->descriptionPath($run);
        $childrenPath = $this->childrenPath($run);
        $run->reserve($reserve);
        $run->attachStatus($status->id());
        $run->start($prompt, $now, self::LEASE_SECONDS);
        if ($requested === null) {
            $this->runs->add($run);
        } else {
            $this->runs->update($run);
        }

        $context = new AgentRunContext(
            $outcomePath,
            $status->name(),
            $role->name(),
            $this->allowedOutcomes($capabilities, $unblocking),
            $commentPath,
            $descriptionPath,
            $budget,
            $profilePath,
            $childrenPath,
            $childTypes,
            $definition->id()->value(),
        );
        $internalState = $workdir->privacyMode() === PrivacyMode::Anonymous
            ? $this->internalState($workdirPath)
            : [];
        $outcome = $this->executor->execute($agent, $workdirPath, $prompt, $context);
        $this->recordUsage($run, $agent, $outcome, $definition->id());

        $description = (new ReadAgentDescription())->execute($descriptionPath);
        if ($description !== null && $capabilities->interactive()) {
            $styledDescription = $this->styler->styleMany([$description], $agent, $profile)[0] ?? $description;
            $this->report->agentDescription($issue, $agent, $styledDescription);
        }

        $rawComments = (new ReadAgentComments())->execute($commentPath);
        $comments = $this->styler->styleMany($rawComments, $agent, $profile);
        $prComments = [];
        foreach ($comments as $body) {
            $text = mb_substr('**' . $agent->name() . ' (' . $role->name() . '):** ' . $body, 0, 1023);
            $this->report->agentComment($issue, $agent, $text);
            $prComments[] = $text;
        }
        if ($profilePath !== '') {
            @unlink($profilePath);
        }
        @unlink($commentPath);
        @unlink($descriptionPath);
        $failure = null;
        $workPublished = false;
        $deliveryBlocked = false;
        $createdChildren = 0;
        if ($outcome->ok && $this->childIssues !== null) {
            try {
                $createdChildren = $this->createChildren($issue, $agent, $childrenPath);
            } catch (\Throwable $error) {
                $outcome = Outcome::failed('could not create child issues: ' . $error->getMessage());
                $failure = ['child issue failed', $error->getMessage()];
            }
        }
        @unlink($childrenPath);
        if ($outcome->ok && ! $unblocking && $status->decomposes() && $childTypes !== [] && $createdChildren === 0) {
            $outcome = Outcome::failed('the stage must create at least one child issue');
            $failure = ['missing child issues', 'Create at least one child with ens issue create.'];
        }
        if ($capabilities->implement() && $workdir->kind() === WorkdirKind::Repository) {
            $blockedPath = $this->blockedInternalPath($workdir, $internalState, $workdirPath);
            if ($blockedPath !== null) {
                $outcome = Outcome::failed('anonymous delivery blocked internal files: ' . $blockedPath);
                $failure = ['internal files changed', 'Anonymous delivery cannot change internal files: ' . $blockedPath];
                $deliveryBlocked = true;
            }
        }
        if ($outcome->ok) {
            if ($capabilities->implement()) {
                $blocked = $this->outcomes->execute($outcomePath);
                if ($blocked->type() !== AgentOutcomeType::None && $blocked->type() !== AgentOutcomeType::Blocked) {
                    $outcome = Outcome::failed('the stage result is not allowed: ' . $blocked->type()->value);
                    $failure = ['invalid stage result', $blocked->reason()];
                } elseif ($blocked->type() === AgentOutcomeType::Blocked) {
                    $outcome = Outcome::failed('blocked: ' . $blocked->reason());
                    $failure = ['run blocked', $blocked->reason()];
                } else {
                    $policy = DeliveryPolicy::forWorkdir($workdir);
                    $branch = $workdir->branch()?->value() ?? '';
                    $commit = $policy->commit($issue, $agent, $role, $status, $branch);
                    $published = $this->vcs->publish($workdir, $workdirPath, $commit);
                    if (! $published->ok) {
                        $outcome = Outcome::failed('the branch was not published: ' . $published->message);
                    } else {
                        $workPublished = true;
                        if ($workdir->ownerIssueId()->value() !== $issue->id()->value()) {
                            $this->advance->afterRun($agent, $issue);
                        } else {
                            $delivery = $this->pullRequests->open($workdir, $issue, $commit);
                            if ($delivery->isFailed()) {
                                $outcome = Outcome::failed($delivery->message());
                            } else {
                                if ($delivery->url() !== null) {
                                    $run->attachPullRequest($delivery->url());
                                }
                                $this->advance->afterRun($agent, $issue);
                            }
                        }
                    }
                }
            } else {
                $discardFailure = $this->discardFailure($workdir, $workdirPath);
                [$outcome, $failure] = $this->stageResult(
                    $this->outcomes->execute($outcomePath),
                    $capabilities,
                    $agent,
                    $issue,
                    $workdir,
                    $role,
                    $unblocking,
                );
                if ($discardFailure !== null && $outcome->ok) {
                    $outcome = Outcome::failed($discardFailure);
                }
            }
        } else {
            if (! $capabilities->implement()) {
                $discardFailure = $this->discardFailure($workdir, $workdirPath);
                if ($discardFailure !== null) {
                    $outcome = Outcome::failed($discardFailure);
                }
            }
        }

        if ($capabilities->implement()
            && ! $workPublished
            && ! $deliveryBlocked
            && $workdir->kind() === WorkdirKind::Repository
            && $workdir->state() !== WorkdirState::Conflict
        ) {
            $preserved = $this->vcs->preserve($workdir, $workdirPath);
            if (! $preserved->ok) {
                $reason = 'the work was not preserved: ' . $preserved->message;
                if ($outcome->ok) {
                    $outcome = Outcome::failed($reason);
                } elseif ($failure !== null) {
                    $failure = [$failure[0], $failure[1] . ' | ' . $reason];
                }
            }
        }

        $workdir->markActive(new DateTimeImmutable());
        $this->workdirs->update($workdir);

        $this->mirrorComments($workdir, $run, $prComments);

        if ($outcome->ok && $issue->readyToMerge()) {
            $this->ensurePullRequest($run, $issue, $workdir);
        }

        @unlink($outcomePath);
        $failureKind = null;
        if (! $outcome->ok && ! $unblocking) {
            $failureKind = $this->classifyFailure($outcome, $failure);
            $run->markFailureKind($failureKind->value);
        }
        $run->complete($outcome, new DateTimeImmutable(), $outcome->budgetReached && $quotaBound);
        $this->runs->update($run);

        if ($unblocking) {
            if ($failure !== null) {
                $this->report->failed($issue, $failure[0], $failure[1]);
            }

            return;
        }

        if ($outcome->ok && $failure === null) {
            return;
        }
        if ($failure !== null && $failure[0] === 'rejection flow missing') {
            $this->report->failed($issue, $failure[0], $failure[1]);

            return;
        }
        $failureKind ??= $this->classifyFailure($outcome, $failure);
        $failures = $this->stageFailures->record(
            $workspaceId,
            $agent->id(),
            $issue->id(),
            $status->id(),
            $now,
            $failureKind,
            $failure[1] ?? $outcome->message,
        );
        $nextModel = $this->nextModelId($agent, $failures);
        $this->report->executionFailed(
            $issue,
            $agent,
            $status,
            $failureKind,
            $failures,
            self::MAX_EXECUTION_FAILURES,
            $definition->id()->value(),
            $nextModel,
        );
    }

    /** @param ?array{0: string, 1: string} $failure */
    private function classifyFailure(Outcome $outcome, ?array $failure): ExecutionFailureKind
    {
        if ($outcome->budgetReached) {
            return ExecutionFailureKind::Budget;
        }
        $name = strtolower($failure[0] ?? '');
        $message = strtolower($outcome->message . ' ' . ($failure[1] ?? ''));
        if ($name === 'missing stage result') {
            return ExecutionFailureKind::MissingResult;
        }
        if ($name === 'invalid stage result') {
            return ExecutionFailureKind::InvalidResult;
        }
        if ($name === 'run blocked') {
            return ExecutionFailureKind::AgentBlocked;
        }
        if (str_contains($message, 'not published') || str_contains($message, 'pull request')) {
            return ExecutionFailureKind::PublishFailed;
        }
        if (str_contains($message, 'timeout') || str_contains($message, 'lost its lease')) {
            return ExecutionFailureKind::Timeout;
        }
        if (str_contains($message, 'context')) {
            return ExecutionFailureKind::Context;
        }
        if (str_contains($message, 'loop')) {
            return ExecutionFailureKind::Loop;
        }
        if (str_contains($message, 'infrastructure') || str_contains($message, 'provider') || str_contains($message, 'connection')) {
            return ExecutionFailureKind::Infrastructure;
        }

        return ExecutionFailureKind::Other;
    }

    private function nextModelId(Agent $agent, int $failures): ?string
    {
        if ($failures >= self::MAX_EXECUTION_FAILURES) {
            return null;
        }
        $chain = $this->escalationChain($agent);
        if ($chain === []) {
            return $this->catalog->resolve($agent->model())->id()->value();
        }
        $offset = max(0, min($failures, count($chain) - 1));

        return $chain[$offset]->id()->value();
    }

    private function ensurePullRequest(Run $run, Issue $issue, Workdir $workdir): void
    {
        if ($run->pullRequestUrl() !== null || $workdir->kind() !== WorkdirKind::Repository) {
            return;
        }
        if ($workdir->ownerIssueId()->value() !== $issue->id()->value()) {
            return;
        }
        $branch = $workdir->branch()?->value();
        if ($branch === null) {
            return;
        }
        $message = DeliveryPolicy::forWorkdir($workdir)->deliveryCommit($issue, $branch);
        $delivery = $this->pullRequests->open($workdir, $issue, $message);
        if ($delivery->url() !== null) {
            $run->attachPullRequest($delivery->url());
        }
    }

    private function limitReason(Agent $agent, DateTimeImmutable $now, Issue $issue, Status $status): ?string
    {
        $definition = $this->selectedModel($agent, $issue, $status, $now) ?? $this->catalog->resolve($agent->model());
        $limits = $definition->limits();
        $dailyBudget = $agent->dailyBudgetMicros();
        $requestsPerMinute = $this->effectiveLimit($agent->requestsPerMinute(), $limits->requestsPerMinute());
        $tokensPerMinute = $this->effectiveLimit($agent->tokensPerMinute(), $limits->tokensPerMinute());
        $spent = $this->usageLedger->chargedSince($agent->id(), $now->setTime(0, 0));
        if ($dailyBudget > 0 && $spent >= $dailyBudget) {
            return sprintf(
                'daily budget reached ($%s of $%s)',
                $this->usd($spent),
                $this->usd($dailyBudget),
            );
        }
        $usage = $this->usageLedger->usageSince($agent->id(), $now->modify('-1 minute'));
        if ($usage->requests() >= $requestsPerMinute) {
            return sprintf(
                'request rate reached (%d requests in the last minute, limit %d)',
                $usage->requests(),
                $requestsPerMinute,
            );
        }
        if ($usage->tokens() >= $tokensPerMinute) {
            return sprintf(
                'token rate reached (%d tokens in the last minute, limit %d)',
                $usage->tokens(),
                $tokensPerMinute,
            );
        }

        return null;
    }

    private function effectiveLimit(int $agentValue, int $modelValue): int
    {
        return $agentValue > 0 ? min($agentValue, $modelValue) : $modelValue;
    }

    private function storageLimit(WorkspaceId $workspaceId): int
    {
        return $this->workspaces->find($workspaceId)?->storageLimitBytes() ?? PlanLimits::STORAGE_BYTES_PER_WORKSPACE;
    }

    private function availableRetail(Agent $agent, DateTimeImmutable $now, ?Run $excluding = null): ?int
    {
        $workspace = $this->workspaces->find($agent->workspaceId());
        $charged = $this->usageLedger->chargedForWorkspace($agent->workspaceId());
        $available = $workspace?->availableMicros($charged, $now);
        if ($available === null) {
            return null;
        }
        $reserved = 0;
        foreach ($this->runs->activeForWorkspace($agent->workspaceId()) as $run) {
            if ($excluding !== null && $run->id()->value() === $excluding->id()->value()) {
                continue;
            }
            $reserved += $run->budgetMicros() ?? 0;
        }

        return max(0, $available - $reserved);
    }

    private function runBudget(
        Agent $agent,
        DateTimeImmutable $now,
        float $factor,
        ?int $availableMicros,
        int $remainingQuotaMicros,
    ): int {
        $budget = $remainingQuotaMicros;
        if ($availableMicros !== null) {
            $budget = min($budget, $this->costBudget($availableMicros, $factor));
        }
        $dailyBudget = $this->dailyBudget($agent, $now, $factor);
        if ($dailyBudget !== null) {
            $budget = min($budget, $dailyBudget);
        }

        return $budget;
    }

    /** @return list<ModelDefinition> */
    private function escalationChain(Agent $agent): array
    {
        return $this->catalog->escalationChain(
            $this->catalog->resolve($agent->model())->id(),
            self::MAX_ESCALATIONS,
        );
    }

    private function failuresToday(Agent $agent, Issue $issue, Status $status, DateTimeImmutable $now): int
    {
        return $this->stageFailures->count($agent->workspaceId(), $agent->id(), $issue->id(), $status->id(), $now);
    }

    private function executionLocked(Agent $agent, Issue $issue, Status $status, DateTimeImmutable $now): bool
    {
        return $this->failuresToday($agent, $issue, $status, $now) >= self::MAX_EXECUTION_FAILURES;
    }

    private function dayStart(DateTimeImmutable $now): DateTimeImmutable
    {
        return $now->setTime(0, 0);
    }

    private function quotaExhausted(Agent $agent, Issue $issue, Status $status, DateTimeImmutable $now): bool
    {
        $definition = $this->selectedModel($agent, $issue, $status, $now);
        if ($definition === null) {
            return true;
        }
        $spent = $this->usageLedger->actualCostFor(
            $agent->id(),
            $issue->id(),
            $status->id(),
            $definition->id(),
            $issue->quotaResetEpoch(),
            $this->dayStart($now),
        );

        return $spent >= $definition->internal()->runBudgetMicros();
    }

    private function selectedModel(Agent $agent, Issue $issue, Status $status, DateTimeImmutable $now): ?ModelDefinition
    {
        $failures = $this->failuresToday($agent, $issue, $status, $now);
        if ($failures >= self::MAX_EXECUTION_FAILURES) {
            return null;
        }
        $chain = $this->escalationChain($agent);
        if ($chain === []) {
            return $this->catalog->resolve($agent->model());
        }
        $offset = max(0, min($failures, count($chain) - 1));

        return $chain[$offset];
    }

    /** @param list<Role> $roles */
    private function roleCapabilities(Agent $agent, Role $role, array $roles): RoleCapabilities
    {
        return $agent->roleIds()->contains($role->id())
            ? RoleCapabilities::fromRoles([$role])
            : RoleCapabilities::fromRoles($roles);
    }

    private function dailyBudget(Agent $agent, DateTimeImmutable $now, float $factor): ?int
    {
        $daily = $agent->dailyBudgetMicros();
        if ($daily <= 0) {
            return null;
        }
        $spent = $this->usageLedger->chargedSince($agent->id(), $now->setTime(0, 0));

        return $this->costBudget(max(0, $daily - $spent), $factor);
    }

    private function runReserve(float $factor): int
    {
        return (int) ceil((float) self::EXPECTED_RUN_COST_MICROS / $factor);
    }

    private function costBudget(int $retailMicros, float $factor): int
    {
        return (int) floor((float) $retailMicros * $factor);
    }

    private function hasBalance(WorkspaceId $workspaceId, DateTimeImmutable $now): bool
    {
        $workspace = $this->workspaces->find($workspaceId);
        $charged = $this->usageLedger->chargedForWorkspace($workspaceId);
        $available = $workspace?->availableMicros($charged, $now);
        if ($available === null) {
            return true;
        }
        $reserved = 0;
        foreach ($this->runs->activeForWorkspace($workspaceId) as $run) {
            $reserved += $run->budgetMicros() ?? 0;
        }

        return $available > $reserved;
    }

    private function usd(int $micros): string
    {
        return number_format($micros / 1_000_000, 6, '.', '');
    }

    private function profileFile(Agent $agent, ?Profile $profile): string
    {
        if ($profile === null) {
            return '';
        }
        $path = (string) tempnam(sys_get_temp_dir(), 'ensemble-profile-');
        file_put_contents($path, json_encode([
            'name' => $profile->name(),
            'style' => $profile->style(),
            'tone' => $profile->tone(),
            'emoji_usage' => $profile->emojiUsage()->value,
            'advanced' => $profile->advanced(),
        ], JSON_THROW_ON_ERROR));

        return $path;
    }

    private function recordUsage(Run $run, Agent $agent, Outcome $outcome, ModelId $modelId): void
    {
        $report = $outcome->usage;
        if ($report === null) {
            return;
        }
        $definition = $this->catalog->resolve($modelId->value());
        $now = new DateTimeImmutable();
        $chargedTotal = 0;
        foreach ($report->entries() as $entry) {
            $charged = $definition->price()->costMicros(
                $entry->inputTokens() + $entry->cacheWriteTokens(),
                $entry->outputTokens(),
                $entry->cacheReadTokens(),
                $entry->reasoningTokens(),
            );
            $chargedTotal += $charged;
            $this->usageLedger->record(new RunUsage(
                RunUsageId::generate(),
                $run->id(),
                $run->workspaceId(),
                $run->agentId(),
                $run->issueId(),
                $definition->id(),
                $entry,
                $charged,
                $now,
            ));
        }
        $this->consumeBonus($run->workspaceId(), $chargedTotal, $now);
    }

    private function consumeBonus(WorkspaceId $workspaceId, int $chargedMicros, DateTimeImmutable $now): void
    {
        if ($chargedMicros <= 0) {
            return;
        }
        $workspace = $this->workspaces->find($workspaceId);
        if ($workspace === null || $workspace->creditMicros() === null || $workspace->bonusMicros() === 0) {
            return;
        }
        $workspace->consumeBonus($chargedMicros, $now);
        $this->workspaces->update($workspace);
    }

    /**
     * @return array{0: Outcome, 1: ?array{0: string, 1: string}}
     */
    private function reject(Agent $agent, Issue $issue, AgentOutcome $outcome): array
    {
        $target = $this->advance->targetFor($issue, $outcome);
        if ($target === null || ! $target->decomposes() || $target->childIssueTypeId() === null || $this->childIssues === null || $this->issueTypes === null) {
            return [Outcome::failed('QA failed without a rework flow'), ['rejection flow missing', 'Configure a test-failed transition to a decomposing status with a child issue type.']];
        }
        $childType = $this->issueTypes->find($issue->workspaceId(), $target->childIssueTypeId());
        if ($childType === null) {
            return [Outcome::failed('QA failed without a rework issue type'), ['rejection flow missing', 'The configured child issue type does not exist.']];
        }
        $findings = $outcome->findings();
        if ($findings === []) {
            $findings = [trim($outcome->reason()) !== '' ? trim($outcome->reason()) : 'QA rejected the issue.'];
        }
        $summary = mb_substr($childType->name() . ': ' . $issue->key()->value() . ' rejection findings', 0, 80);
        $description = 'QA rejection by ' . $agent->name() . "\n\nReason:\n" . $outcome->reason() . "\n\nChecklist:\n";
        foreach ($findings as $index => $finding) {
            $description .= '- [ ] ' . ($index + 1) . '. ' . $finding . "\n";
        }
        try {
            $child = $this->childIssues->execute($issue, $childType->key()->value(), $summary, mb_substr($description, 0, 4095), null, [], $agent->name());
        } catch (\Throwable $error) {
            return [Outcome::failed('could not create rework issue: ' . $error->getMessage()), ['rejection flow missing', $error->getMessage()]];
        }
        $this->advance->afterRun($agent, $issue, $outcome);
        $this->report->rejectionCreated($issue, $child, $agent);

        return [Outcome::succeeded('QA rejected; rework ' . $child->key()->value() . ' created'), null];
    }

    /**
     * @return array{0: Outcome, 1: ?array{0: string, 1: string}}
     */
    private function stageResult(
        AgentOutcome $outcome,
        RoleCapabilities $capabilities,
        Agent $agent,
        Issue $issue,
        Workdir $workdir,
        Role $role,
        bool $unblocking = false,
    ): array {
        if ($unblocking) {
            return $this->unblockResult($outcome, $agent, $issue, $role);
        }
        $type = $outcome->type();
        $reason = $outcome->reason();

        if ($type === AgentOutcomeType::None) {
            return $capabilities->requiresOutcome()
                ? [Outcome::failed('no review/test result was reported'), ['missing stage result', 'The agent did not report a result with ens.']]
                : $this->advanceAfter($agent, $issue, 'stage done', $outcome);
        }

        if (! in_array($type->value, $this->allowedOutcomes($capabilities, false), true)) {
            return [Outcome::failed('the stage result is not allowed: ' . $type->value), ['invalid stage result', $reason]];
        }

        return match ($type) {
            AgentOutcomeType::Blocked => [Outcome::failed('blocked: ' . $reason), ['run blocked', $reason]],
            AgentOutcomeType::TestFailed => $this->reject($agent, $issue, $outcome),
            AgentOutcomeType::ChangesRequested => $this->advanceAfter($agent, $issue, 'review requested changes', $outcome),
            AgentOutcomeType::TestPassed => $this->qaPassed($issue, $workdir),
            AgentOutcomeType::ReviewApproved => $this->reviewApproved($agent, $issue, $workdir),
            default => [Outcome::failed('invalid stage result'), ['invalid stage result', $reason]],
        };
    }

    /** @return array{0: Outcome, 1: ?array{0: string, 1: string}} */
    private function unblockResult(AgentOutcome $outcome, Agent $agent, Issue $issue, Role $role): array
    {
        if ($outcome->type() === AgentOutcomeType::Unblocked) {
            $this->report->unblocked($issue, $agent, $role, $outcome->reason());

            return [Outcome::succeeded('issue unblocked'), null];
        }
        if ($outcome->type() === AgentOutcomeType::Blocked) {
            return [Outcome::failed('blocked: ' . $outcome->reason()), ['run blocked', $outcome->reason()]];
        }

        return [Outcome::failed('no unblock result was reported'), ['missing unblock result', 'Use ens unblock --reason.']];
    }

    private function discardFailure(Workdir $workdir, string $path): ?string
    {
        $discarded = $this->vcs->discard($workdir, $path);

        return $discarded->ok ? null : 'local changes were not discarded: ' . $discarded->message;
    }

    /** @return array{0: Outcome, 1: null} */
    private function qaPassed(Issue $issue, Workdir $workdir): array
    {
        $this->report->readyToMerge($issue, $workdir->branch()?->value() ?? 'the branch');

        return [Outcome::succeeded('QA passed; waiting for merge'), null];
    }

    /** @return array{0: Outcome, 1: null} */
    private function reviewApproved(Agent $agent, Issue $issue, Workdir $workdir): array
    {
        if ($workdir->kind() !== WorkdirKind::Repository) {
            return $this->advanceAfter($agent, $issue, 'review approved');
        }
        $this->report->reviewApproved($issue, $workdir->branch()?->value() ?? 'the branch');

        return [Outcome::succeeded('Review approved; waiting for merge'), null];
    }

    /** @return array{0: Outcome, 1: null} */
    private function advanceAfter(Agent $agent, Issue $issue, string $message, ?AgentOutcome $outcome = null): array
    {
        $this->advance->afterRun($agent, $issue, $outcome);

        return [Outcome::succeeded($message), null];
    }

    /** @param list<Role> $roles */
    private function promptRole(Agent $agent, array $roles): Role
    {
        foreach ($roles as $role) {
            if ($agent->roleIds()->contains($role->id())) {
                return $role;
            }
        }

        return $roles[0];
    }

    /** @return list<string> */
    private function allowedOutcomes(RoleCapabilities $capabilities, bool $unblocking): array
    {
        if ($unblocking) {
            return ['blocked', 'unblocked'];
        }
        $allowed = ['blocked'];
        if ($capabilities->review()) {
            $allowed[] = 'review_approved';
            $allowed[] = 'changes_requested';
        }
        if ($capabilities->test()) {
            $allowed[] = 'test_passed';
            $allowed[] = 'test_failed';
        }

        return array_values(array_unique($allowed));
    }

    private function outcomePath(Run $run): string
    {
        $directory = sys_get_temp_dir() . '/ensemble-outcomes';
        if (! is_dir($directory)) {
            @mkdir($directory, 0775, true);
        }

        $path = $directory . '/' . $run->id()->value() . '.json';
        @unlink($path);

        return $path;
    }

    private function commentPath(Run $run): string
    {
        $directory = sys_get_temp_dir() . '/ensemble-comments';
        if (! is_dir($directory)) {
            @mkdir($directory, 0775, true);
        }

        $path = $directory . '/' . $run->id()->value() . '.jsonl';
        @unlink($path);

        return $path;
    }

    private function descriptionPath(Run $run): string
    {
        $directory = sys_get_temp_dir() . '/ensemble-descriptions';
        if (! is_dir($directory)) {
            @mkdir($directory, 0775, true);
        }

        $path = $directory . '/' . $run->id()->value() . '.json';
        @unlink($path);

        return $path;
    }

    /** @return array<string, string> */
    private function internalState(string $path): array
    {
        $state = [];
        foreach (['.ens', '.ensemble', '.agents', 'AGENTS.md', 'ENSEMBLE.md'] as $name) {
            $target = $path . '/' . $name;
            if (is_file($target)) {
                $state[$name] = (string) hash_file('sha256', $target);
            } elseif (is_dir($target)) {
                $state[$name . '/'] = 'directory';
                $this->collectInternalState($target, $name, $state);
            }
        }
        ksort($state);

        return $state;
    }

    /** @param array<string, string> $state */
    private function collectInternalState(string $target, string $prefix, array &$state): void
    {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($target, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST,
        );
        /** @var SplFileInfo $file */
        foreach ($iterator as $file) {
            $relative = $prefix . '/' . $iterator->getSubPathName();
            if ($file->isDir()) {
                $state[$relative . '/'] = 'directory';
            } else {
                $state[$relative] = (string) hash_file('sha256', $file->getPathname());
            }
        }
    }

    /** @param array<string, string> $before */
    private function blockedInternalPath(Workdir $workdir, array $before, string $path): ?string
    {
        if ($workdir->privacyMode() !== PrivacyMode::Anonymous) {
            return null;
        }
        $after = $this->internalState($path);
        if (file_exists($path . '/.git')) {
            return $this->firstInternalChange($before, $after);
        }

        return $this->firstPresentInternalPath($after);
    }

    /** @param array<string, string> $state */
    private function firstPresentInternalPath(array $state): ?string
    {
        foreach (array_keys($state) as $file) {
            if (! str_ends_with($file, '/')) {
                return $file;
            }
        }
        foreach (array_keys($state) as $file) {
            return rtrim($file, '/');
        }

        return null;
    }

    /**
     * @param array<string, string> $before
     * @param array<string, string> $after
     */
    private function firstInternalChange(array $before, array $after): ?string
    {
        foreach ($after as $file => $hash) {
            if (! str_ends_with($file, '/') && ($before[$file] ?? null) !== $hash) {
                return $file;
            }
        }
        foreach ($after as $file => $hash) {
            if (str_ends_with($file, '/') && ($before[$file] ?? null) !== $hash) {
                return rtrim($file, '/');
            }
        }
        foreach (array_keys($before) as $file) {
            if (! array_key_exists($file, $after)) {
                return rtrim($file, '/');
            }
        }

        return null;
    }

    /** @param list<string> $bodies */
    private function mirrorComments(Workdir $workdir, Run $run, array $bodies): void
    {
        if ($bodies === [] || ! DeliveryPolicy::forWorkdir($workdir)->commentsAllowed()) {
            return;
        }

        $url = $run->pullRequestUrl()
            ?? $this->latestPullRequestUrl($workdir->workspaceId(), $run->issueId());
        if ($url === null || preg_match('#/pull/(\d+)(?:\D|$)#', $url, $matches) !== 1) {
            return;
        }

        foreach ($bodies as $body) {
            $mirrored = $this->pullRequests->comment($workdir, (int) $matches[1], $body);
            if (! $mirrored->ok) {
                error_log('pull request comment mirror failed: ' . $mirrored->message);
            }
        }
    }

    private function latestPullRequestUrl(WorkspaceId $workspaceId, IssueId $issueId): ?string
    {
        foreach (array_reverse($this->runs->forIssue($workspaceId, $issueId)) as $run) {
            $url = $run->pullRequestUrl();
            if ($url !== null) {
                return $url;
            }
        }

        return null;
    }

    /** The subtasks-done trigger: parents outside agent statuses move when their latest child activity allows. */
    private function advanceWaitingParents(WorkspaceId $workspaceId): void
    {
        $owned = $this->ownedStatusIds($workspaceId);
        foreach ($this->issues->forWorkspaceByPriority($workspaceId) as $issue) {
            if ($issue->blocked() || in_array($issue->statusId()->value(), $owned, true)) {
                continue;
            }

            if ($this->isFinal($issue->workspaceId(), $issue->statusId())) {
                continue;
            }

            $this->advance->waiting($issue);
        }
    }

    private function isFinal(WorkspaceId $workspaceId, StatusId $statusId): bool
    {
        $status = $this->statuses->find($workspaceId, $statusId);
        if ($status === null) {
            return false;
        }

        return $status->type() === StatusType::Final;
    }

    /** @return list<string> */
    private function ownedStatusIds(WorkspaceId $workspaceId): array
    {
        $ids = [];
        foreach ($this->agents->forWorkspace($workspaceId) as $agent) {
            if (! $agent->active()) {
                continue;
            }

            foreach ($this->statuses->ownedByRoles($workspaceId, $agent->roleIds()) as $status) {
                $ids[$status->id()->value()] = $status->id()->value();
            }
        }

        return array_values($ids);
    }

    private function reclaimExpired(DateTimeImmutable $now): void
    {
        foreach ($this->runs->withExpiredLeases() as $run) {
            $run->reclaim($now);
            $issue = $this->issues->findById($run->workspaceId(), $run->issueId());
            $statusId = $run->statusId() ?? $issue?->statusId();
            $status = $statusId === null ? null : $this->statuses->find($run->workspaceId(), $statusId);
            $agent = $this->agents->find($run->workspaceId(), $run->agentId());
            if (! $run->unblocking() && $issue !== null && $status !== null && $agent !== null) {
                $run->markFailureKind(ExecutionFailureKind::Timeout->value);
                $failures = $this->stageFailures->record(
                    $run->workspaceId(),
                    $agent->id(),
                    $issue->id(),
                    $status->id(),
                    $now,
                    ExecutionFailureKind::Timeout,
                    'the run lost its lease',
                );
                $this->report->executionFailed(
                    $issue,
                    $agent,
                    $status,
                    ExecutionFailureKind::Timeout,
                    $failures,
                    self::MAX_EXECUTION_FAILURES,
                    $run->modelId() ?? $agent->model(),
                    $this->nextModelId($agent, $failures),
                );
            }
            $this->runs->update($run);
        }
    }
}
