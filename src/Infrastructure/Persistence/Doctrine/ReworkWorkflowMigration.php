<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine;

use Doctrine\DBAL\Connection;

final readonly class ReworkWorkflowMigration
{
    public function __construct(private Connection $connection)
    {
    }

    public function run(): void
    {
        $now = (new \DateTimeImmutable())->format('Y-m-d H:i:s');
        $workflows = $this->connection->fetchAllAssociative('SELECT id, workspace_id, key FROM workflows');
        foreach ($workflows as $workflow) {
            if (! in_array($workflow['key'], ['epic-workflow', 'story-workflow'], true)) {
                continue;
            }
            $workflowId = (string) $workflow['id'];
            $workspaceId = (string) $workflow['workspace_id'];
            $levels = $this->connection->fetchAllAssociative(
                'SELECT id, key, level FROM issue_types WHERE workflow_id = ? ORDER BY position, id',
                [$workflowId],
            );
            if ($levels === []) {
                continue;
            }
            $maxLevel = max(array_map(static fn(array $row): int => (int) $row['level'], $levels));
            if ($maxLevel === 0) {
                $this->migrateEpicWorkflow($workspaceId, $workflowId, $now);
            }
            if (in_array(1, array_map(static fn(array $row): int => (int) $row['level'], $levels), true)) {
                $this->migrateStoryWorkflow($workspaceId, $workflowId, $now);
            }
        }
        $this->backfillChildIssueTypes($now);
    }

    private function migrateEpicWorkflow(string $workspaceId, string $workflowId, string $now): void
    {
        $approved = $this->status($workspaceId, $workflowId, 'approved');
        $story = $this->issueType($workspaceId, 1, 'story');
        if ($approved !== null && $story !== null) {
            $this->connection->executeStatement(
                'UPDATE statuses SET decomposes = TRUE, child_issue_type_id = ?, updated_at = ? WHERE id = ?',
                [$story, $now, $approved],
            );
        }
        $assessing = $this->status($workspaceId, $workflowId, 'assessing');
        $rejected = $this->status($workspaceId, $workflowId, 'rejected');
        if ($assessing !== null && $approved !== null) {
            $this->upsertTransition($workspaceId, $workflowId, $assessing, $approved, 'user', 'buy-in', true, $now);
        }
        if ($assessing !== null && $rejected !== null) {
            $this->upsertTransition($workspaceId, $workflowId, $assessing, $rejected, 'user', 'reject', false, $now);
        }
    }

    private function migrateStoryWorkflow(string $workspaceId, string $workflowId, string $now): void
    {
        $testing = $this->status($workspaceId, $workflowId, 'testing');
        if ($testing === null) {
            return;
        }
        $fix = $this->issueType($workspaceId, 2, 'fix');
        $feat = $this->issueType($workspaceId, 2, 'feat');
        $hotfix = $this->issueType($workspaceId, 2, 'hotfix');
        $evaluating = $this->status($workspaceId, $workflowId, 'evaluating');
        if ($evaluating !== null && $feat !== null) {
            $this->connection->executeStatement(
                'UPDATE statuses SET decomposes = TRUE, child_issue_type_id = ? WHERE id = ?',
                [$feat, $evaluating],
            );
        }
        $rejected = $this->ensureStatus($workspaceId, $workflowId, 'rejected', 'Rejected', $now);
        $this->connection->executeStatement(
            'UPDATE statuses SET decomposes = TRUE, child_issue_type_id = ? WHERE id = ?',
            [$fix, $rejected],
        );
        $this->connection->executeStatement('DELETE FROM status_roles WHERE status_id = ?', [$rejected]);
        $hotfixing = $this->ensureStatus($workspaceId, $workflowId, 'hotfixing', 'Hotfixing', $now);
        $this->connection->executeStatement(
            'UPDATE statuses SET decomposes = TRUE, child_issue_type_id = ? WHERE id = ?',
            [$hotfix, $hotfixing],
        );
        $this->connection->executeStatement('DELETE FROM status_roles WHERE status_id = ?', [$hotfixing]);

        $deploying = $this->status($workspaceId, $workflowId, 'deploying');
        if ($deploying !== null) {
            $this->upsertTransition($workspaceId, $workflowId, $testing, $deploying, 'system', 'deploy', false, $now, 'test-passed');
            $this->upsertTransition($workspaceId, $workflowId, $testing, $rejected, 'system', 'reject', false, $now, 'test-failed');
            $this->upsertTransition($workspaceId, $workflowId, $rejected, $testing, 'system', 'fixed', false, $now);
        }
        $verifying = $this->status($workspaceId, $workflowId, 'verifying');
        $implemented = $this->status($workspaceId, $workflowId, 'implemented');
        $reverting = $this->status($workspaceId, $workflowId, 'reverting');
        if ($verifying !== null && $implemented !== null) {
            $this->upsertTransition($workspaceId, $workflowId, $verifying, $implemented, 'system', 'close', false, $now, 'test-passed');
        }
        if ($verifying !== null && $reverting !== null) {
            $this->upsertTransition($workspaceId, $workflowId, $verifying, $reverting, 'user', 'revert', false, $now);
        }
        if ($verifying !== null) {
            $this->upsertTransition($workspaceId, $workflowId, $verifying, $hotfixing, 'system', 'hotfix', false, $now, 'test-failed');
        }
        if ($deploying !== null) {
            $this->upsertTransition($workspaceId, $workflowId, $hotfixing, $deploying, 'system', 'redeploy', false, $now);
        }
        $reverted = $this->status($workspaceId, $workflowId, 'reverted');
        if ($reverted !== null) {
            $this->connection->executeStatement(
                'DELETE FROM transitions WHERE workflow_id = ? AND from_status_id = ? AND to_status_id = ?',
                [$workflowId, $reverted, $hotfixing],
            );
        }
        $this->addStatusToBoardColumn($workspaceId, $workflowId, $testing, $rejected);
    }

    private function addStatusToBoardColumn(string $workspaceId, string $workflowId, string $anchorStatusId, string $statusId): void
    {
        $columns = $this->connection->fetchAllAssociative(
            'SELECT id, status_ids FROM board_columns WHERE workspace_id = ?',
            [$workspaceId],
        );
        foreach ($columns as $column) {
            $ids = json_decode((string) $column['status_ids'], true);
            if (! is_array($ids) || ! in_array($anchorStatusId, $ids, true) || in_array($statusId, $ids, true)) {
                continue;
            }
            $ids[] = $statusId;
            $this->connection->executeStatement(
                'UPDATE board_columns SET status_ids = ?, updated_at = ? WHERE id = ?',
                [(string) json_encode(array_values($ids)), (new \DateTimeImmutable())->format('Y-m-d H:i:s'), $column['id']],
            );
        }
    }

    private function backfillChildIssueTypes(string $now): void
    {
        $statuses = $this->connection->fetchAllAssociative(
            'SELECT s.id, s.workspace_id, s.workflow_id, s.key FROM statuses s WHERE s.decomposes = TRUE AND s.child_issue_type_id IS NULL',
        );
        foreach ($statuses as $status) {
            $parentLevel = $this->connection->fetchOne(
                'SELECT MIN(level) FROM issue_types WHERE workflow_id = ?',
                [$status['workflow_id']],
            );
            if (! is_numeric($parentLevel)) {
                continue;
            }
            $parentLevel = (int) $parentLevel;
            $desiredKey = match ($status['key']) {
                'approved' => 'story',
                'evaluating' => 'feat',
                'rejected' => 'fix',
                'hotfixing' => 'hotfix',
                default => null,
            };
            $candidates = $this->connection->fetchAllAssociative(
                'SELECT id, key FROM issue_types WHERE workspace_id = ? AND level = ? ORDER BY position, id',
                [$status['workspace_id'], $parentLevel + 1],
            );
            if ($candidates === []) {
                continue;
            }
            $chosen = (string) $candidates[0]['id'];
            foreach ($candidates as $candidate) {
                if ($desiredKey !== null && $candidate['key'] === $desiredKey) {
                    $chosen = (string) $candidate['id'];
                    break;
                }
            }
            $this->connection->executeStatement(
                'UPDATE statuses SET child_issue_type_id = ?, updated_at = ? WHERE id = ?',
                [$chosen, $now, $status['id']],
            );
        }
    }

    private function ensureStatus(string $workspaceId, string $workflowId, string $key, string $name, string $now): string
    {
        $existing = $this->status($workspaceId, $workflowId, $key);
        if ($existing !== null) {
            return $existing;
        }
        $id = bin2hex(random_bytes(16));
        $position = (int) $this->connection->fetchOne(
            'SELECT COALESCE(MAX(position), 0) + 1 FROM statuses WHERE workflow_id = ?',
            [$workflowId],
        );
        $this->connection->executeStatement(
            'INSERT INTO statuses (id, workspace_id, workflow_id, key, name, type, color, position, decomposes, archives_on_entry, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, FALSE, FALSE, ?, ?)',
            [$id, $workspaceId, $workflowId, $key, $name, 'transitional', '#4c9aff', $position, $now, $now],
        );

        return $id;
    }

    private function upsertTransition(
        string $workspaceId,
        string $workflowId,
        string $from,
        string $to,
        string $actor,
        string $name,
        bool $collectsBudget,
        string $now,
        ?string $outcome = null,
    ): void {
        $existing = $this->connection->fetchOne(
            'SELECT id FROM transitions WHERE workflow_id = ? AND from_status_id = ? AND to_status_id = ? ORDER BY id LIMIT 1',
            [$workflowId, $from, $to],
        );
        if ($existing !== false && $existing !== null) {
            $this->connection->executeStatement(
                'UPDATE transitions SET actor = ?, outcome = ?, name = ?, collects_budget = ?, updated_at = ? WHERE id = ?',
                [$actor, $outcome, $name, $collectsBudget ? 'TRUE' : 'FALSE', $now, $existing],
            );

            return;
        }
        $this->connection->executeStatement(
            'INSERT INTO transitions (id, workspace_id, workflow_id, from_status_id, to_status_id, actor, outcome, name, collects_budget, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [bin2hex(random_bytes(16)), $workspaceId, $workflowId, $from, $to, $actor, $outcome, $name, $collectsBudget ? 'TRUE' : 'FALSE', $now, $now],
        );
    }

    private function status(string $workspaceId, string $workflowId, string $key): ?string
    {
        /** @var mixed $value */
        $value = $this->connection->fetchOne(
            'SELECT id FROM statuses WHERE workspace_id = ? AND workflow_id = ? AND key = ?',
            [$workspaceId, $workflowId, $key],
        );

        return is_string($value) ? $value : null;
    }

    private function issueType(string $workspaceId, int $level, string $key): ?string
    {
        /** @var mixed $value */
        $value = $this->connection->fetchOne(
            'SELECT id FROM issue_types WHERE workspace_id = ? AND level = ? AND key = ?',
            [$workspaceId, $level, $key],
        );
        if (! is_string($value)) {
            /** @var mixed $fallback */
            $fallback = $this->connection->fetchOne(
                'SELECT id FROM issue_types WHERE workspace_id = ? AND level = ? ORDER BY position, id LIMIT 1',
                [$workspaceId, $level],
            );

            return is_string($fallback) ? $fallback : null;
        }

        return $value;
    }
}
