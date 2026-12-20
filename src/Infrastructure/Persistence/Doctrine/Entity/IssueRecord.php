<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'issues')]
#[ORM\UniqueConstraint(name: 'uniq_issues_workspace_key', columns: ['workspace_id', 'key'])]
#[ORM\UniqueConstraint(name: 'uniq_issues_workflow_rank', columns: ['workflow_id', 'rank'])]
#[ORM\Index(name: 'idx_issues_workspace', columns: ['workspace_id'])]
#[ORM\Index(name: 'idx_issues_status', columns: ['status_id'])]
#[ORM\Index(name: 'idx_issues_type', columns: ['issue_type_id'])]
#[ORM\Index(name: 'idx_issues_workflow', columns: ['workflow_id'])]
final class IssueRecord
{
    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 32)]
    private string $id;

    #[ORM\Column(name: 'workspace_id', type: 'string', length: 32)]
    private string $workspaceId;

    #[ORM\Column(type: 'string', length: 16)]
    private string $key;

    #[ORM\Column(name: 'issue_type_id', type: 'string', length: 32)]
    private string $issueTypeId;

    #[ORM\Column(name: 'workflow_id', type: 'string', length: 32, nullable: true)]
    private ?string $workflowId;

    #[ORM\Column(name: 'pending_status_id', type: 'string', length: 32, nullable: true)]
    private ?string $pendingStatusId;

    #[ORM\Column(name: 'status_id', type: 'string', length: 32)]
    private string $statusId;

    #[ORM\Column(type: 'string', length: 80)]
    private string $summary;

    #[ORM\Column(type: 'text')]
    private string $description;

    #[ORM\Column(type: 'string', length: 64)]
    private string $reporter;

    #[ORM\Column(name: 'assignee_id', type: 'string', length: 64, nullable: true)]
    private ?string $assigneeId;

    #[ORM\Column(type: 'string', length: 64)]
    private string $worker;

    #[ORM\Column(type: 'boolean')]
    private bool $blocked;

    #[ORM\Column(name: 'ready_to_merge', type: 'boolean', options: ['default' => false])]
    private bool $readyToMerge = false;

    /** @var array<string, mixed> */
    #[ORM\Column(name: 'field_values', type: 'json')]
    private array $fieldValues;

    #[ORM\Column(name: 'workdir_id', type: 'string', length: 32, nullable: true)]
    private ?string $workdirId;

    #[ORM\Column(name: 'parent_key', type: 'string', length: 16, nullable: true)]
    private ?string $parentKey;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'updated_at', type: 'datetime_immutable')]
    private DateTimeImmutable $updatedAt;

    #[ORM\Column(name: 'entered_at', type: 'datetime_immutable')]
    private DateTimeImmutable $enteredAt;

    #[ORM\Column(type: 'integer', options: ['default' => 0])]
    private int $rank;

    #[ORM\Column(name: 'archived_at', type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $archivedAt;

    #[ORM\Column(name: 'quota_reset_epoch', type: 'integer', options: ['default' => 0])]
    private int $quotaResetEpoch;

    #[ORM\Column(name: 'blocked_reason', type: 'text', nullable: true)]
    private ?string $blockedReason;

    #[ORM\Column(name: 'approved_budget_cents', type: 'bigint', nullable: true)]
    private ?int $approvedBudgetCents;

    #[ORM\Column(name: 'budget_approved_at', type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $budgetApprovedAt;

    #[ORM\Column(name: 'budget_approved_by', type: 'string', length: 160, nullable: true)]
    private ?string $budgetApprovedBy;

    /** @param array<string, mixed> $fieldValues */
    public function __construct(
        string $id,
        string $workspaceId,
        string $key,
        string $issueTypeId,
        string $statusId,
        string $summary,
        string $description,
        string $reporter,
        ?string $assigneeId,
        string $worker,
        bool $blocked,
        array $fieldValues,
        ?string $workdirId,
        ?string $parentKey,
        DateTimeImmutable $createdAt,
        DateTimeImmutable $updatedAt,
        DateTimeImmutable $enteredAt,
        int $rank,
        bool $readyToMerge = false,
        ?DateTimeImmutable $archivedAt = null,
        ?string $workflowId = null,
        ?string $pendingStatusId = null,
        int $quotaResetEpoch = 0,
        ?string $blockedReason = null,
        ?int $approvedBudgetCents = null,
        ?DateTimeImmutable $budgetApprovedAt = null,
        ?string $budgetApprovedBy = null,
    ) {
        $this->id = $id;
        $this->workspaceId = $workspaceId;
        $this->key = $key;
        $this->issueTypeId = $issueTypeId;
        $this->statusId = $statusId;
        $this->summary = $summary;
        $this->description = $description;
        $this->reporter = $reporter;
        $this->assigneeId = $assigneeId;
        $this->worker = $worker;
        $this->blocked = $blocked;
        $this->readyToMerge = $readyToMerge;
        $this->fieldValues = $fieldValues;
        $this->workdirId = $workdirId;
        $this->parentKey = $parentKey;
        $this->createdAt = $createdAt;
        $this->updatedAt = $updatedAt;
        $this->enteredAt = $enteredAt;
        $this->rank = $rank;
        $this->archivedAt = $archivedAt;
        $this->workflowId = $workflowId;
        $this->pendingStatusId = $pendingStatusId;
        $this->quotaResetEpoch = $quotaResetEpoch;
        $this->blockedReason = $blockedReason;
        $this->approvedBudgetCents = $approvedBudgetCents;
        $this->budgetApprovedAt = $budgetApprovedAt;
        $this->budgetApprovedBy = $budgetApprovedBy;
    }

    public function id(): string { return $this->id; }
    public function workspaceId(): string { return $this->workspaceId; }
    public function key(): string { return $this->key; }
    public function issueTypeId(): string { return $this->issueTypeId; }
    public function statusId(): string { return $this->statusId; }
    public function summary(): string { return $this->summary; }
    public function description(): string { return $this->description; }
    public function reporter(): string { return $this->reporter; }
    public function assigneeId(): ?string { return $this->assigneeId; }
    public function worker(): string { return $this->worker; }
    public function blocked(): bool { return $this->blocked; }

    public function readyToMerge(): bool { return $this->readyToMerge; }
    public function workdirId(): ?string { return $this->workdirId; }
    public function parentKey(): ?string { return $this->parentKey; }
    /** @return array<string, mixed> */
    public function fieldValues(): array { return $this->fieldValues; }
    public function createdAt(): DateTimeImmutable { return $this->createdAt; }
    public function updatedAt(): DateTimeImmutable { return $this->updatedAt; }
    public function enteredAt(): DateTimeImmutable { return $this->enteredAt; }
    public function rank(): int { return $this->rank; }

    public function workflowId(): ?string { return $this->workflowId; }

    public function pendingStatusId(): ?string { return $this->pendingStatusId; }
    public function archivedAt(): ?DateTimeImmutable { return $this->archivedAt; }
    public function quotaResetEpoch(): int { return $this->quotaResetEpoch; }
    public function blockedReason(): ?string { return $this->blockedReason; }
    public function approvedBudgetCents(): ?int { return $this->approvedBudgetCents; }
    public function budgetApprovedAt(): ?DateTimeImmutable { return $this->budgetApprovedAt; }
    public function budgetApprovedBy(): ?string { return $this->budgetApprovedBy; }

    /** @param array<string, mixed> $fieldValues */
    public function sync(
        string $statusId,
        string $summary,
        string $description,
        ?string $assigneeId,
        string $worker,
        bool $blocked,
        array $fieldValues,
        ?string $workdirId,
        ?string $parentKey,
        DateTimeImmutable $updatedAt,
        DateTimeImmutable $enteredAt,
        int $rank,
        bool $readyToMerge,
        ?DateTimeImmutable $archivedAt = null,
        ?string $pendingStatusId = null,
        int $quotaResetEpoch = 0,
        ?string $blockedReason = null,
        ?int $approvedBudgetCents = null,
        ?DateTimeImmutable $budgetApprovedAt = null,
        ?string $budgetApprovedBy = null,
    ): void {
        $this->statusId = $statusId;
        $this->summary = $summary;
        $this->description = $description;
        $this->assigneeId = $assigneeId;
        $this->worker = $worker;
        $this->blocked = $blocked;
        $this->readyToMerge = $readyToMerge;
        $this->fieldValues = $fieldValues;
        $this->workdirId = $workdirId;
        $this->parentKey = $parentKey;
        $this->updatedAt = $updatedAt;
        $this->enteredAt = $enteredAt;
        $this->rank = $rank;
        $this->archivedAt = $archivedAt;
        $this->pendingStatusId = $pendingStatusId;
        $this->quotaResetEpoch = $quotaResetEpoch;
        $this->blockedReason = $blockedReason;
        $this->approvedBudgetCents = $approvedBudgetCents;
        $this->budgetApprovedAt = $budgetApprovedAt;
        $this->budgetApprovedBy = $budgetApprovedBy;
    }
}
