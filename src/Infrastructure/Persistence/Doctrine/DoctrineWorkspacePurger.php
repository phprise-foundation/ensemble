<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine;

use App\Domain\Contract\Tenancy\WorkspacePurger;
use App\Domain\Tenancy\WorkspaceId;
use Doctrine\DBAL\Connection;
use Override;
use Throwable;

final readonly class DoctrineWorkspacePurger implements WorkspacePurger
{
    private const TABLES = [
        'run_usage',
        'runs',
        'issue_events',
        'issue_comments',
        'credential_audits',
        'scoped_credentials',
        'issues',
        'workdirs',
        'board_columns',
        'boards',
        'transitions',
        'statuses',
        'field_definitions',
        'issue_types',
        'workflows',
        'agents',
        'roles',
        'profiles',
        'teams',
        'repositories',
        'workspace_secrets',
        'workspace_chat_messages',
        'issue_sequences',
        'workspace_members',
    ];

    public function __construct(private Connection $connection)
    {
    }

    #[Override]
    public function purge(WorkspaceId $workspaceId): void
    {
        $this->connection->beginTransaction();
        try {
            $parameters = ['workspace' => $workspaceId->value()];
            $this->connection->executeStatement(
                'DELETE FROM status_roles WHERE status_id IN (SELECT id FROM statuses WHERE workspace_id = :workspace)',
                $parameters,
            );
            $this->connection->executeStatement(
                'DELETE FROM agent_roles WHERE agent_id IN (SELECT id FROM agents WHERE workspace_id = :workspace)',
                $parameters,
            );
            foreach (self::TABLES as $table) {
                $this->connection->executeStatement(
                    sprintf('DELETE FROM %s WHERE workspace_id = :workspace', $table),
                    $parameters,
                );
            }
            $this->connection->executeStatement('DELETE FROM workspaces WHERE id = :workspace', $parameters);
            $this->connection->commit();
        } catch (Throwable $error) {
            $this->connection->rollBack();
            throw $error;
        }
    }
}
