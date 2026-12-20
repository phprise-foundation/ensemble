<?php

declare(strict_types=1);

namespace App\Interface\Http\Kanban;

use App\Domain\Contract\Runner\RunUsageRepository;
use App\Domain\Contract\Runner\StageFailureRepository;
use App\Domain\Kanban\Issue;
use App\Domain\Kanban\Workdir;
use DateTimeImmutable;

final class IssuePresenter
{
    public function __construct(
        private ?RunUsageRepository $usage = null,
        private ?StageFailureRepository $failures = null,
    ) {
    }

    /** @return array<string, mixed> */
    public function present(Issue $issue, ?Workdir $workdir = null): array
    {
        return [
            'id' => $issue->id()->value(),
            'key' => $issue->key()->value(),
            'workspaceId' => $issue->workspaceId()->value(),
            'issueTypeId' => $issue->issueTypeId()->value(),
            'statusId' => $issue->statusId()->value(),
            'summary' => $issue->summary(),
            'description' => $issue->description(),
            'reporter' => $issue->reporter(),
            'assigneeId' => $issue->assigneeId(),
            'worker' => $issue->worker(),
            'blocked' => $issue->blocked(),
            'blockedReason' => $issue->blockedReason(),
            'readyToMerge' => $issue->readyToMerge(),
            'archivedAt' => $issue->archivedAt()?->format(DATE_ATOM),
            'fields' => $issue->fieldValues()->all(),
            'parentKey' => $issue->parentKey()?->value(),
            'workdirId' => $issue->workdirId()?->value(),
            'canMerge' => $workdir !== null && $workdir->ownerIssueId()->value() === $issue->id()->value(),
            'repositoryId' => $workdir?->repositoryId()?->value(),
            'workdirState' => $workdir?->state()->value,
            'budget' => $this->budget($issue),
            'execution' => $this->execution($issue),
            'createdAt' => $issue->createdAt()->format(DATE_ATOM),
            'updatedAt' => $issue->updatedAt()->format(DATE_ATOM),
            'enteredAt' => $issue->enteredAt()->format(DATE_ATOM),
            'rank' => $issue->rank(),
        ];
    }

    /** @return array<string, mixed> */
    private function execution(Issue $issue): array
    {
        $now = new DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $failures = $this->failures?->forIssue($issue->workspaceId(), $issue->id(), $now) ?? [];

        return [
            'limit' => 3,
            'day' => $now->format('Y-m-d'),
            'agents' => array_map(static fn($failure): array => [
                'agentId' => $failure->agentId()->value(),
                'statusId' => $failure->statusId()->value(),
                'failures' => $failure->count(),
                'locked' => $failure->count() >= 3,
                'lastKind' => $failure->lastKind()->value,
            ], $failures),
        ];
    }

    /** @return array<string, mixed>|null */
    private function budget(Issue $issue): ?array
    {
        $cents = $issue->approvedBudgetCents();
        if ($cents === null || $issue->budgetApprovedAt() === null) {
            return null;
        }
        $approvedMicros = $cents * 10_000;
        $upstream = $this->usage?->chargedForIssueTree($issue->workspaceId(), $issue->key(), null, $issue->budgetApprovedAt()) ?? 0;
        $development = $this->usage?->chargedForIssueTree($issue->workspaceId(), $issue->key(), $issue->budgetApprovedAt()) ?? 0;

        return [
            'approvedUsdt' => number_format($cents / 100, 2, '.', ''),
            'approvedAt' => $issue->budgetApprovedAt()->format(DATE_ATOM),
            'approvedBy' => $issue->budgetApprovedBy(),
            'upstreamConsumedUsdt' => $this->usdt($upstream),
            'developmentConsumedUsdt' => $this->usdt($development),
            'totalConsumedUsdt' => $this->usdt($upstream + $development),
            'remainingUsdt' => $this->usdt(max(0, $approvedMicros - $development)),
            'overBudget' => $development > $approvedMicros,
        ];
    }

    private function usdt(int $micros): string
    {
        return number_format($micros / 1_000_000, 2, '.', '');
    }

    /** @return array<string, mixed> */
    public function presentReference(Issue $issue): array
    {
        return [
            'key' => $issue->key()->value(),
            'summary' => $issue->summary(),
            'statusId' => $issue->statusId()->value(),
            'assigneeId' => $issue->assigneeId(),
            'archivedAt' => $issue->archivedAt()?->format(DATE_ATOM),
        ];
    }

    /**
     * @param list<Issue> $issues
     * @return list<array<string, mixed>>
     */
    public function presentReferences(array $issues): array
    {
        return array_map(fn (Issue $issue): array => $this->presentReference($issue), $issues);
    }

    /**
     * @param list<Issue> $issues
     * @param array<string, Workdir> $workdirs
     * @return list<array<string, mixed>>
     */
    public function presentMany(array $issues, array $workdirs = []): array
    {
        return array_map(
            function (Issue $issue) use ($workdirs): array {
                $workdirId = $issue->workdirId()?->value();

                return $this->present($issue, $workdirId === null ? null : ($workdirs[$workdirId] ?? null));
            },
            $issues,
        );
    }
}
