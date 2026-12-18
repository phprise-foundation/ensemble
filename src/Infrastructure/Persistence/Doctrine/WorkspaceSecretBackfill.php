<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine;

use Doctrine\DBAL\Connection;

/** @psalm-api */
final readonly class WorkspaceSecretBackfill
{
    public function __construct(private Connection $connection)
    {
    }

    public function run(): void
    {
        if (! $this->hasTable('workspace_secrets') || ! $this->hasTable('scoped_credentials')) {
            return;
        }
        $this->connection->executeStatement(
            "INSERT INTO scoped_credentials (id, workspace_id, scope_type, scope_id, name, ciphertext, created_at, updated_at)
             SELECT id, workspace_id, 'workspace', workspace_id, name, ciphertext, created_at, updated_at
             FROM workspace_secrets
             ON CONFLICT DO NOTHING",
        );
    }

    private function hasTable(string $table): bool
    {
        return (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM information_schema.tables WHERE table_name = :table',
            ['table' => $table],
        ) > 0;
    }
}
