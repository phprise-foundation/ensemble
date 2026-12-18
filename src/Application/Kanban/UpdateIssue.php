<?php

declare(strict_types=1);

namespace App\Application\Kanban;

use App\Application\Tenancy\WorkspaceGuard;
use App\Domain\Contract\Kanban\FieldDefinitionRepository;
use App\Domain\Contract\Kanban\IssueEventRepository;
use App\Domain\Contract\Kanban\IssueRepository;
use App\Domain\Contract\Kanban\IssueTypeRepository;
use App\Domain\Contract\Team\AgentRepository;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Domain\Kanban\Issue;
use App\Domain\Kanban\IssueEvent;
use App\Domain\Kanban\IssueEventId;
use App\Domain\Kanban\IssueEventType;
use App\Domain\Kanban\IssueId;
use App\Domain\Kanban\IssueKey;
use App\Domain\Kanban\IssueTypeId;
use App\Domain\Team\AgentId;
use App\Domain\Tenancy\User;
use App\Domain\Tenancy\WorkspaceId;
use DateTimeImmutable;
use InvalidArgumentException;

final readonly class UpdateIssue
{
    public function __construct(
        private IssueRepository $issues,
        private IssueTypeRepository $issueTypes,
        private FieldDefinitionRepository $fields,
        private ValidateFieldValues $validateFields,
        private IssueEventRepository $events,
        private AgentRepository $agents,
        private WorkspaceGuard $guard,
    ) {
    }

    /** @param array<string, mixed> $fieldValues */
    public function execute(
        User $actor,
        WorkspaceId $workspaceId,
        IssueKey $key,
        ?string $summary,
        ?string $description,
        bool $assigneeProvided,
        ?string $assigneeId,
        bool $blockedProvided,
        ?bool $blocked,
        bool $fieldsProvided,
        array $fieldValues,
        bool $readyToMergeProvided = false,
        ?bool $readyToMerge = null,
        bool $parentProvided = false,
        ?IssueKey $parentKey = null,
    ): Issue {
        $this->guard->assertMember($actor, $workspaceId);
        $issue = $this->issues->find($workspaceId, $key) ?? throw NotFoundException::issue();
        if ($parentProvided) {
            $this->assertReparentable($workspaceId, $issue, $parentKey);
        }
        $previousParent = $issue->parentKey();
        $previousAssignee = $issue->assigneeId();
        $summaryChanged = $summary !== null && $summary !== $issue->summary();
        $descriptionChanged = $description !== null && $description !== $issue->description();
        $assigneeChanged = $assigneeProvided && $assigneeId !== $previousAssignee;
        $parentChanged = $parentProvided && !$this->sameParent($previousParent, $parentKey);
        $manualUnblock = $blockedProvided && $blocked === false && $issue->blocked();

        if ($summaryChanged) {
            $issue->rename($summary);
        }
        if ($descriptionChanged) {
            $issue->describe($description);
        }
        if ($assigneeProvided) {
            $issue->assign($assigneeId);
        }
        if ($blockedProvided && $blocked !== null) {
            $issue->block($blocked);
        }
        if ($manualUnblock) {
            $issue->resetQuota();
        }
        if ($readyToMergeProvided && $readyToMerge !== null) {
            $readyToMerge ? $issue->markReadyToMerge() : $issue->clearReadyToMerge();
        }
        if ($fieldsProvided) {
            $issue->changeFieldValues($this->validateFields->execute(
                $this->fields->forIssueType($workspaceId, $issue->issueTypeId()),
                $fieldValues,
            ));
        }
        if ($parentChanged) {
            $issue->changeParent($parentKey);
        }
        $changed = $summaryChanged || $descriptionChanged || $assigneeChanged
            || $blockedProvided || $readyToMergeProvided || $fieldsProvided || $parentChanged;
        if ($changed) {
            $issue->touch(new DateTimeImmutable());
            $this->issues->update($issue);
        }

        $actorLogin = $actor->login()->value();
        if ($summaryChanged) {
            $this->record($workspaceId, $issue->id(), IssueEventType::Summary, $actorLogin, $summary);
        }
        if ($descriptionChanged) {
            $this->record($workspaceId, $issue->id(), IssueEventType::Description, $actorLogin, 'Description updated');
        }
        if ($assigneeChanged) {
            $this->record(
                $workspaceId,
                $issue->id(),
                IssueEventType::Assignee,
                $actorLogin,
                sprintf(
                    '%s → %s',
                    $this->assigneeLabel($workspaceId, $previousAssignee),
                    $this->assigneeLabel($workspaceId, $assigneeId),
                ),
            );
        }
        if ($parentChanged) {
            $this->record(
                $workspaceId,
                $issue->id(),
                IssueEventType::Parent,
                $actorLogin,
                $this->parentLabel($previousParent) . ' -> ' . $this->parentLabel($parentKey),
            );
        }

        return $issue;
    }

    private function assertReparentable(WorkspaceId $workspaceId, Issue $issue, ?IssueKey $parentKey): void
    {
        if ($issue->archived()) {
            throw new ValidationException('parentKey', 'An archived issue cannot change its parent.');
        }
        if ($parentKey === null) {
            return;
        }
        $parent = $this->parentIssue($workspaceId, $parentKey);
        $this->assertParentLevel($workspaceId, $issue, $parent);
        if ($parent->key()->value() === $issue->key()->value()) {
            throw new ValidationException('parentKey', 'An issue cannot be its own parent.');
        }
        if ($this->isDescendant($workspaceId, $issue->key(), $parent->key())) {
            throw new ValidationException('parentKey', 'The parent cannot be a descendant of the issue.');
        }
    }

    private function parentIssue(WorkspaceId $workspaceId, IssueKey $parentKey): Issue
    {
        $parent = $this->issues->find($workspaceId, $parentKey)
            ?? throw new ValidationException('parentKey', 'The parent issue does not exist in this workspace.');
        if ($parent->archived()) {
            throw new ValidationException('parentKey', 'An archived issue cannot be used as a parent.');
        }

        return $parent;
    }

    private function assertParentLevel(WorkspaceId $workspaceId, Issue $issue, Issue $parent): void
    {
        $ownLevel = $this->typeLevel($workspaceId, $issue->issueTypeId());
        if ($ownLevel === 0) {
            throw new ValidationException('parentKey', 'A top-level issue cannot have a parent.');
        }
        $parentLevel = $this->typeLevel($workspaceId, $parent->issueTypeId());
        if ($parentLevel !== $ownLevel - 1) {
            throw new ValidationException('parentKey', 'The parent issue type must be exactly one level above the issue.');
        }
    }

    private function typeLevel(WorkspaceId $workspaceId, IssueTypeId $issueTypeId): int
    {
        $type = $this->issueTypes->find($workspaceId, $issueTypeId) ?? throw NotFoundException::issueType();

        return $type->level()->value();
    }

    private function sameParent(?IssueKey $current, ?IssueKey $next): bool
    {
        return $current?->value() === $next?->value();
    }

    private function parentLabel(?IssueKey $parentKey): string
    {
        return $parentKey?->value() ?? 'Root';
    }

    private function isDescendant(WorkspaceId $workspaceId, IssueKey $issueKey, IssueKey $candidate): bool
    {
        $children = $this->childrenByParent($workspaceId);
        $visited = [];
        $pending = [$issueKey->value()];
        while ($pending !== []) {
            $current = array_shift($pending);
            if (isset($visited[$current])) {
                continue;
            }
            $visited[$current] = true;
            foreach ($children[$current] ?? [] as $child) {
                if ($child === $candidate->value()) {
                    return true;
                }
                $pending[] = $child;
            }
        }

        return false;
    }

    /** @return array<string, list<string>> */
    private function childrenByParent(WorkspaceId $workspaceId): array
    {
        $children = [];
        foreach ($this->issues->forWorkspace($workspaceId) as $issue) {
            $parentKey = $issue->parentKey()?->value() ?? '';
            $children[$parentKey][] = $issue->key()->value();
        }

        return $children;
    }

    private function record(
        WorkspaceId $workspaceId,
        IssueId $issueId,
        IssueEventType $type,
        string $actor,
        ?string $summary,
    ): void {
        $this->events->add(new IssueEvent(
            IssueEventId::generate(),
            $workspaceId,
            $issueId,
            $type,
            null,
            null,
            $actor,
            $summary,
        ));
    }

    private function assigneeLabel(WorkspaceId $workspaceId, ?string $assigneeId): string
    {
        if ($assigneeId === null || $assigneeId === '') {
            return 'Unassigned';
        }

        try {
            $agent = $this->agents->find($workspaceId, new AgentId($assigneeId));
        } catch (InvalidArgumentException) {
            return $assigneeId;
        }

        return $agent?->name() ?? $assigneeId;
    }
}
