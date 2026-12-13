<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine;

use App\Domain\Kanban\IssueTypeColor;
use Doctrine\DBAL\Connection;

final readonly class IssueTypeColorMigration
{
    public function __construct(private Connection $connection)
    {
    }

    public function run(): void
    {
        if (! $this->hasTable()) {
            return;
        }

        $indexes = [];
        foreach ($this->rows() as $row) {
            $workflowId = (string) $row['workflow_id'];
            $index = $indexes[$workflowId] ?? 0;
            $this->connection->executeStatement(
                'UPDATE issue_types SET color = :color WHERE id = :id',
                ['color' => IssueTypeColor::at($index)->value(), 'id' => (string) $row['id']],
            );
            $indexes[$workflowId] = $index + 1;
        }
    }

    /** @return list<array<string, mixed>> */
    private function rows(): array
    {
        return $this->connection->fetchAllAssociative(
            'SELECT id, workflow_id FROM issue_types ORDER BY workflow_id, position, id',
        );
    }

    private function hasTable(): bool
    {
        return (int) $this->connection->fetchOne(
            "SELECT COUNT(*) FROM information_schema.tables WHERE table_name = 'issue_types'",
        ) > 0;
    }
}
