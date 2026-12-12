<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine;

use Doctrine\DBAL\Connection;

final readonly class IssueOrderingMigration
{
    public function __construct(private Connection $connection)
    {
    }

    public function run(): void
    {
        if (! $this->hasTable('issues')) {
            return;
        }
        $this->renamePositionToRank();
        $this->addWorkflowColumn();
        if ((int) $this->connection->fetchOne('SELECT COUNT(*) FROM issues WHERE workflow_id IS NULL') === 0) {
            return;
        }
        $this->connection->beginTransaction();

        try {
            $this->connection->executeStatement(
                'UPDATE issues i
                 SET workflow_id = it.workflow_id
                 FROM issue_types it
                 WHERE it.id = i.issue_type_id AND i.workflow_id IS NULL',
            );
            if ($this->hasIndex('uniq_issues_workflow_rank')) {
                $this->connection->executeStatement('UPDATE issues SET rank = rank + 1000000');
            }
            $this->renumber();
            $this->connection->commit();
        } catch (\Throwable $error) {
            $this->connection->rollBack();

            throw $error;
        }
    }

    private function renamePositionToRank(): void
    {
        if ($this->hasColumn('rank') || ! $this->hasColumn('position')) {
            return;
        }
        $this->connection->executeStatement('ALTER TABLE issues RENAME COLUMN position TO rank');
    }

    private function addWorkflowColumn(): void
    {
        if ($this->hasColumn('workflow_id')) {
            return;
        }
        $this->connection->executeStatement('ALTER TABLE issues ADD COLUMN workflow_id VARCHAR(32) NULL');
    }

    private function renumber(): void
    {
        $this->connection->executeStatement(
            'WITH ordered AS (
                 SELECT i.id,
                        row_number() OVER (ORDER BY i.workflow_id, s.position, i.rank, i.created_at) AS position
                 FROM issues i
                 JOIN statuses s ON s.id = i.status_id
             )
             UPDATE issues SET rank = ordered.position
             FROM ordered
             WHERE issues.id = ordered.id',
        );
    }

    private function hasTable(string $table): bool
    {
        return (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM information_schema.tables WHERE table_name = :table',
            ['table' => $table],
        ) > 0;
    }

    private function hasColumn(string $column): bool
    {
        return (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM information_schema.columns WHERE table_name = :table AND column_name = :column',
            ['table' => 'issues', 'column' => $column],
        ) > 0;
    }

    private function hasIndex(string $index): bool
    {
        return (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM pg_indexes WHERE tablename = :table AND indexname = :index',
            ['table' => 'issues', 'index' => $index],
        ) > 0;
    }
}
