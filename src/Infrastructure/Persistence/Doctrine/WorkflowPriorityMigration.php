<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine;

use Doctrine\DBAL\Connection;

final readonly class WorkflowPriorityMigration
{
    public function __construct(private Connection $connection)
    {
    }

    public function run(): void
    {
        $this->connection->executeStatement(
            'UPDATE workflows w
             SET priority = CASE
                 WHEN (SELECT MAX(it.level) FROM issue_types it WHERE it.workflow_id = w.id) = 2 THEN 1
                 WHEN (SELECT MAX(it.level) FROM issue_types it WHERE it.workflow_id = w.id) = 1 THEN 2
                 WHEN (SELECT MAX(it.level) FROM issue_types it WHERE it.workflow_id = w.id) = 0 THEN 3
                 ELSE 10
             END
             WHERE w.priority = 0',
        );
    }
}
