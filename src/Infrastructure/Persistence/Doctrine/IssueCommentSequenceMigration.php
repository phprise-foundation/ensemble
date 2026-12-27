<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;

final readonly class IssueCommentSequenceMigration
{
    private const SEQUENCE = 'issue_comments_sequence_seq';

    public function __construct(private Connection $connection)
    {
    }

    public function run(): void
    {
        if (!$this->connection->getDatabasePlatform() instanceof PostgreSQLPlatform) {
            return;
        }
        if (!$this->hasTable('issue_comments')) {
            return;
        }
        $this->addColumn();
        $this->createSequence();
        $this->backfill();
        $this->alignSequence();
        $this->applyDefaultAndNotNull();
        $this->createIndexes();
    }

    private function addColumn(): void
    {
        if ($this->hasColumn('issue_comments', 'sequence')) {
            return;
        }
        $this->connection->executeStatement('ALTER TABLE issue_comments ADD COLUMN sequence BIGINT');
    }

    private function createSequence(): void
    {
        $this->connection->executeStatement('CREATE SEQUENCE IF NOT EXISTS ' . self::SEQUENCE);
        $this->connection->executeStatement(
            'ALTER SEQUENCE ' . self::SEQUENCE . ' OWNED BY issue_comments.sequence',
        );
    }

    private function backfill(): void
    {
        $this->connection->executeStatement(
            'WITH ordered AS (
                 SELECT id, row_number() OVER (ORDER BY created_at ASC, id ASC) AS position
                 FROM issue_comments
                 WHERE sequence IS NULL
             ),
             base AS (
                 SELECT COALESCE(MAX(sequence), 0) AS offset FROM issue_comments
             )
             UPDATE issue_comments comments
             SET sequence = ordered.position + base.offset
             FROM ordered, base
             WHERE comments.id = ordered.id',
        );
    }

    private function alignSequence(): void
    {
        $this->connection->executeStatement(
            "SELECT setval(
                 '" . self::SEQUENCE . "',
                 GREATEST(
                     COALESCE((SELECT MAX(sequence) FROM issue_comments), 0),
                     (SELECT last_value FROM " . self::SEQUENCE . ")
                 ),
                 (SELECT COUNT(*) > 0 FROM issue_comments) OR (SELECT is_called FROM " . self::SEQUENCE . ")
             )",
        );
    }

    private function applyDefaultAndNotNull(): void
    {
        $this->connection->executeStatement(
            'ALTER TABLE issue_comments ALTER COLUMN sequence SET DEFAULT nextval(\'' . self::SEQUENCE . '\')',
        );
        $this->connection->executeStatement(
            'ALTER TABLE issue_comments ALTER COLUMN sequence SET NOT NULL',
        );
    }

    private function createIndexes(): void
    {
        $this->connection->executeStatement(
            'CREATE INDEX IF NOT EXISTS idx_issue_comments_workspace_created
             ON issue_comments (workspace_id, created_at, sequence)',
        );
        $this->connection->executeStatement(
            'CREATE INDEX IF NOT EXISTS idx_issue_comments_workspace_sequence
             ON issue_comments (workspace_id, sequence)',
        );
        if ($this->hasTable('agents')) {
            $this->connection->executeStatement(
                'CREATE INDEX IF NOT EXISTS idx_agents_workspace_name ON agents (workspace_id, name)',
            );
        }
    }

    private function hasTable(string $table): bool
    {
        return (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM information_schema.tables WHERE table_name = :table',
            ['table' => $table],
        ) > 0;
    }

    private function hasColumn(string $table, string $column): bool
    {
        return (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM information_schema.columns WHERE table_name = :table AND column_name = :column',
            ['table' => $table, 'column' => $column],
        ) > 0;
    }
}
