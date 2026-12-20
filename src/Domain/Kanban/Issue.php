<?php

declare(strict_types=1);

namespace App\Domain\Kanban;

use App\Domain\Exception\ValidationException;
use App\Domain\Tenancy\WorkspaceId;
use DateTimeImmutable;
use Phprise\Common\ValueObject\StringObject;

final class Issue
{
    private StringObject $summary;
    private StringObject $description;
    private StringObject $reporter;
    private ?string $assigneeId;
    private string $worker;
    private bool $blocked;
    private bool $readyToMerge;
    private FieldValues $fieldValues;
    private StatusId $statusId;
    private int $rank;
    private ?WorkdirId $workdirId;
    private ?IssueKey $parentKey;
    private DateTimeImmutable $updatedAt;
    private DateTimeImmutable $enteredAt;
    private ?DateTimeImmutable $archivedAt;
    private int $quotaResetEpoch;
    private ?string $blockedReason;
    private ?int $approvedBudgetCents;
    private ?DateTimeImmutable $budgetApprovedAt;
    private ?string $budgetApprovedBy;

    public function __construct(
        private readonly IssueId $id,
        private readonly IssueKey $key,
        private readonly WorkspaceId $workspaceId,
        private readonly IssueTypeId $issueTypeId,
        StatusId $statusId,
        string $summary,
        string $description,
        string $reporter,
        ?string $assigneeId = null,
        FieldValues $fieldValues = new FieldValues(),
        private readonly ?DateTimeImmutable $createdAt = null,
        ?WorkdirId $workdirId = null,
        ?IssueKey $parentKey = null,
        int $rank = 0,
        ?DateTimeImmutable $archivedAt = null,
        private readonly ?WorkflowId $workflowId = null,
        private ?StatusId $pendingStatusId = null,
        int $quotaResetEpoch = 0,
        ?string $blockedReason = null,
        ?int $approvedBudgetCents = null,
        ?DateTimeImmutable $budgetApprovedAt = null,
        ?string $budgetApprovedBy = null,
    ) {
        $this->summary = new StringObject($this->validSummary($summary));
        $this->description = new StringObject($this->validDescription($description));
        $this->reporter = new StringObject($this->validReporter($reporter));
        $this->assigneeId = $this->validAssignee($assigneeId);
        $this->worker = '';
        $this->blocked = false;
        $this->readyToMerge = false;
        $this->fieldValues = $fieldValues;
        $this->statusId = $statusId;
        $this->rank = $rank;
        $this->workdirId = $workdirId;
        $this->parentKey = $parentKey;
        $this->updatedAt = $this->createdAt();
        $this->enteredAt = $this->createdAt();
        $this->archivedAt = $archivedAt;
        $this->quotaResetEpoch = $quotaResetEpoch;
        $this->blockedReason = $blockedReason;
        $this->approvedBudgetCents = $approvedBudgetCents;
        $this->budgetApprovedAt = $budgetApprovedAt;
        $this->budgetApprovedBy = $budgetApprovedBy;
    }

    public function id(): IssueId
    {
        return $this->id;
    }

    public function key(): IssueKey
    {
        return $this->key;
    }

    public function workspaceId(): WorkspaceId
    {
        return $this->workspaceId;
    }

    public function issueTypeId(): IssueTypeId
    {
        return $this->issueTypeId;
    }

    public function statusId(): StatusId
    {
        return $this->statusId;
    }

    public function rank(): int
    {
        return $this->rank;
    }

    public function workflowId(): ?WorkflowId
    {
        return $this->workflowId;
    }

    public function pendingStatusId(): ?StatusId
    {
        return $this->pendingStatusId;
    }

    public function pendTransition(StatusId $statusId): void
    {
        $this->pendingStatusId = $statusId;
    }

    public function clearPendingTransition(): void
    {
        $this->pendingStatusId = null;
    }

    public function archivedAt(): ?DateTimeImmutable
    {
        return $this->archivedAt;
    }

    public function archived(): bool
    {
        return $this->archivedAt !== null;
    }

    public function archive(DateTimeImmutable $at): void
    {
        $this->archivedAt = $at;
        $this->updatedAt = $at;
    }

    public function restoreArchive(DateTimeImmutable $at): void
    {
        $this->archivedAt = null;
        $this->updatedAt = $at;
    }

    public function restoreArchived(?DateTimeImmutable $at): void
    {
        $this->archivedAt = $at;
    }

    public function changeRank(int $rank): void
    {
        if ($rank < 0) {
            throw new ValidationException('rank', 'Rank must not be negative.');
        }
        $this->rank = $rank;
    }

    public function workdirId(): ?WorkdirId
    {
        return $this->workdirId;
    }

    public function parentKey(): ?IssueKey
    {
        return $this->parentKey;
    }

    public function assignWorkdir(WorkdirId $workdirId): void
    {
        $this->workdirId = $workdirId;
    }

    public function changeParent(?IssueKey $parentKey): void
    {
        $this->parentKey = $parentKey;
    }

    public function summary(): string
    {
        return $this->summary->getValue();
    }

    public function description(): string
    {
        return $this->description->getValue();
    }

    public function reporter(): string
    {
        return $this->reporter->getValue();
    }

    public function assigneeId(): ?string
    {
        return $this->assigneeId;
    }

    public function worker(): string
    {
        return $this->worker;
    }

    public function blocked(): bool
    {
        return $this->blocked;
    }

    public function readyToMerge(): bool
    {
        return $this->readyToMerge;
    }

    public function fieldValues(): FieldValues
    {
        return $this->fieldValues;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt ?? new DateTimeImmutable();
    }

    public function updatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function enteredAt(): DateTimeImmutable
    {
        return $this->enteredAt;
    }

    public function rename(string $summary): void
    {
        $this->summary = new StringObject($this->validSummary($summary));
    }

    public function describe(string $description): void
    {
        $this->description = new StringObject($this->validDescription($description));
    }

    public function assign(?string $assigneeId): void
    {
        $this->assigneeId = $this->validAssignee($assigneeId);
    }

    public function assignWorker(string $worker): void
    {
        $this->worker = trim($worker);
    }

    public function clearWorker(): void
    {
        $this->worker = '';
    }

    public function block(bool $blocked, ?string $reason = null): void
    {
        $this->blocked = $blocked;
        $this->blockedReason = $blocked ? ($reason ?? $this->blockedReason) : null;
    }

    public function restoreBlocked(bool $blocked, ?string $reason = null): void
    {
        $this->blocked = $blocked;
        $this->blockedReason = $reason;
    }

    public function blockedReason(): ?string
    {
        return $this->blockedReason;
    }

    public function approvedBudgetCents(): ?int
    {
        return $this->approvedBudgetCents;
    }

    public function budgetApprovedAt(): ?DateTimeImmutable
    {
        return $this->budgetApprovedAt;
    }

    public function budgetApprovedBy(): ?string
    {
        return $this->budgetApprovedBy;
    }

    public function approveBudget(int $cents, DateTimeImmutable $at, string $approvedBy): void
    {
        if ($cents < 0) {
            throw new ValidationException('budget', 'The approved budget must not be negative.');
        }
        $this->approvedBudgetCents = $cents;
        $this->budgetApprovedAt = $at;
        $this->budgetApprovedBy = $approvedBy;
    }

    public function quotaResetEpoch(): int
    {
        return $this->quotaResetEpoch;
    }

    public function resetQuota(): void
    {
        $this->quotaResetEpoch++;
    }

    public function markReadyToMerge(): void
    {
        $this->readyToMerge = true;
    }

    public function clearReadyToMerge(): void
    {
        $this->readyToMerge = false;
    }

    public function restoreReadyToMerge(bool $readyToMerge): void
    {
        $this->readyToMerge = $readyToMerge;
    }

    public function changeFieldValues(FieldValues $fieldValues): void
    {
        $this->fieldValues = $fieldValues;
    }

    public function moveTo(StatusId $statusId, DateTimeImmutable $at): void
    {
        $this->statusId = $statusId;
        $this->enteredAt = $at;
        $this->updatedAt = $at;
    }

    public function touch(DateTimeImmutable $at): void
    {
        $this->updatedAt = $at;
    }

    public function restoreTimestamps(DateTimeImmutable $updatedAt, DateTimeImmutable $enteredAt): void
    {
        $this->updatedAt = $updatedAt;
        $this->enteredAt = $enteredAt;
    }

    private function validSummary(string $summary): string
    {
        $normalized = trim($summary);
        if ($normalized === '' || mb_strlen($normalized) > 80) {
            throw new ValidationException('summary', 'Summary must have 1 to 80 characters.');
        }

        return $normalized;
    }

    private function validDescription(string $description): string
    {
        if (mb_strlen($description) > 4095) {
            throw new ValidationException('description', 'Description must have at most 4095 characters.');
        }

        return $description;
    }

    private function validReporter(string $reporter): string
    {
        $normalized = trim($reporter);
        if ($normalized === '' || mb_strlen($normalized) > 64) {
            throw new ValidationException('reporter', 'Reporter must have 1 to 64 characters.');
        }

        return $normalized;
    }

    private function validAssignee(?string $assigneeId): ?string
    {
        if ($assigneeId === null || trim($assigneeId) === '') {
            return null;
        }
        $normalized = trim($assigneeId);
        if (mb_strlen($normalized) > 64) {
            throw new ValidationException('assigneeId', 'Assignee must have at most 64 characters.');
        }

        return $normalized;
    }
}
