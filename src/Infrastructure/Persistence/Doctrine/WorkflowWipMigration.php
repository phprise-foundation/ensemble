<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine;

use Doctrine\DBAL\Connection;

final readonly class WorkflowWipMigration
{
    public function __construct(private Connection $connection)
    {
    }

    public function run(): void
    {
        $this->connection->executeStatement(
            'UPDATE workflows w
             SET wip_limit = 1
             WHERE w.wip_limit IS NULL
               AND (SELECT MAX(it.level) FROM issue_types it WHERE it.workflow_id = w.id) = 1',
        );
    }
}
