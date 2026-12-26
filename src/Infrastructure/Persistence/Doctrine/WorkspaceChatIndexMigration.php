<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine;

use Doctrine\DBAL\Connection;

final readonly class WorkspaceChatIndexMigration
{
    private const TABLE = 'workspace_chat_messages';
    private const INDEX = 'idx_workspace_chat_messages_workspace_sequence';

    public function __construct(private Connection $connection)
    {
    }

    public function run(): void
    {
        if (! $this->hasTable() || $this->isDescending()) {
            return;
        }
        $this->connection->executeStatement('DROP INDEX IF EXISTS ' . self::INDEX);
        $this->connection->executeStatement(
            'CREATE INDEX ' . self::INDEX . ' ON ' . self::TABLE . ' (workspace_id, sequence DESC)',
        );
    }

    private function hasTable(): bool
    {
        return (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM information_schema.tables WHERE table_name = :table',
            ['table' => self::TABLE],
        ) > 0;
    }

    private function isDescending(): bool
    {
        /** @var mixed $definition */
        $definition = $this->connection->fetchOne(
            'SELECT indexdef FROM pg_indexes WHERE tablename = :table AND indexname = :index',
            ['table' => self::TABLE, 'index' => self::INDEX],
        );

        return is_string($definition) && str_contains(strtoupper($definition), 'DESC');
    }
}
