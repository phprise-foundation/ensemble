<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Throwable;

final readonly class StatusWorkflowMigration
{
    public function __construct(private Connection $connection)
    {
    }

    public function run(): void
    {
        if (!$this->connection->getDatabasePlatform() instanceof PostgreSQLPlatform) {
            return;
        }
        if (!$this->hasLegacyColumn()) {
            return;
        }

        $duplicates = $this->duplicates();
        if ($duplicates === []) {
            return;
        }

        $this->connection->beginTransaction();
        try {
            foreach ($duplicates as $duplicate => $keeper) {
                $this->merge($duplicate, $keeper);
            }
            $this->deduplicateTransitions();
            $this->connection->commit();
        } catch (Throwable $exception) {
            $this->connection->rollBack();
            throw $exception;
        }
    }

    private function hasLegacyColumn(): bool
    {
        return $this->connection->fetchOne(
            "SELECT 1 FROM information_schema.columns WHERE table_name = 'statuses' AND column_name = 'issue_type_id'",
        ) !== false;
    }

    /** @return array<string, string> duplicate id => keeper id */
    private function duplicates(): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT id, workspace_id, workflow_id, key FROM statuses ORDER BY workspace_id, workflow_id, key, created_at, id',
        );

        $keepers = [];
        $duplicates = [];
        foreach ($rows as $row) {
            $identity = (string) $row['workspace_id'] . '|' . (string) $row['workflow_id'] . '|' . (string) $row['key'];
            if (!isset($keepers[$identity])) {
                $keepers[$identity] = (string) $row['id'];
                continue;
            }
            $duplicates[(string) $row['id']] = $keepers[$identity];
        }

        return $duplicates;
    }

    private function merge(string $duplicate, string $keeper): void
    {
        $references = [
            ['issues', 'status_id'],
            ['issue_events', 'from_status_id'],
            ['issue_events', 'to_status_id'],
            ['transitions', 'from_status_id'],
            ['transitions', 'to_status_id'],
        ];
        foreach ($references as [$table, $column]) {
            $this->connection->executeStatement(
                sprintf('UPDATE %s SET %s = :keeper WHERE %s = :duplicate', $table, $column, $column),
                ['keeper' => $keeper, 'duplicate' => $duplicate],
            );
        }

        $this->connection->executeStatement(
            'INSERT INTO status_roles (status_id, role_id) SELECT :keeper, role_id FROM status_roles WHERE status_id = :duplicate ON CONFLICT DO NOTHING',
            ['keeper' => $keeper, 'duplicate' => $duplicate],
        );
        $this->connection->executeStatement('DELETE FROM status_roles WHERE status_id = :duplicate', ['duplicate' => $duplicate]);
        $this->mergeBoardColumns($duplicate, $keeper);
        $this->connection->executeStatement('DELETE FROM statuses WHERE id = :duplicate', ['duplicate' => $duplicate]);
    }

    private function mergeBoardColumns(string $duplicate, string $keeper): void
    {
        $rows = $this->connection->fetchAllAssociative('SELECT id, status_ids FROM board_columns');
        foreach ($rows as $row) {
            $statusIds = json_decode((string) $row['status_ids'], true);
            if (!is_array($statusIds) || !in_array($duplicate, $statusIds, true)) {
                continue;
            }
            $merged = array_values(array_unique(array_map(
                static fn(string $id): string => $id === $duplicate ? $keeper : $id,
                array_map(static fn(mixed $id): string => (string) $id, $statusIds),
            )));
            $this->connection->executeStatement(
                'UPDATE board_columns SET status_ids = :statusIds WHERE id = :id',
                ['statusIds' => json_encode($merged, JSON_THROW_ON_ERROR), 'id' => (string) $row['id']],
            );
        }
    }

    private function deduplicateTransitions(): void
    {
        $this->connection->executeStatement(
            'DELETE FROM transitions t USING transitions d
             WHERE t.workspace_id = d.workspace_id
               AND t.workflow_id = d.workflow_id
               AND t.from_status_id = d.from_status_id
               AND t.to_status_id = d.to_status_id
               AND t.actor = d.actor
               AND COALESCE(t.outcome, \'\') = COALESCE(d.outcome, \'\')
               AND t.id > d.id',
        );
    }
}
