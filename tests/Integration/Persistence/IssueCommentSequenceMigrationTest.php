<?php

declare(strict_types=1);

namespace App\Tests\Integration\Persistence;

use App\Infrastructure\Persistence\Doctrine\DoctrineEntityManagerFactory;
use App\Infrastructure\Persistence\Doctrine\IssueCommentSequenceMigration;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Throwable;

final class IssueCommentSequenceMigrationTest extends TestCase
{
    private DoctrineEntityManagerFactory $factory;
    private Connection $connection;

    protected function setUp(): void
    {
        try {
            $this->factory = DoctrineEntityManagerFactory::fromEnvironment(true);
            $this->connection = $this->factory->recreateSchema()->getConnection();
        } catch (Throwable $error) {
            self::markTestSkipped('PostgreSQL test database unavailable: ' . $error->getMessage());
        }
    }

    public function testNewSchemaHasDefaultSequence(): void
    {
        $this->assertSequenceDefault();

        $this->factory->createWithSchema();
        $this->assertSequenceDefault();

        $first = $this->insertComment('c1', '2026-01-01 00:00:01');
        $second = $this->insertComment('c2', '2026-01-01 00:00:02');

        self::assertSame('1', $this->sequenceOf($first));
        self::assertSame('2', $this->sequenceOf($second));
    }

    public function testBackfillsLegacyCommentsDeterministicallyAndIsIdempotent(): void
    {
        $this->dropSequenceColumn();
        $this->insertLegacyComment('c3', '2026-01-01 00:00:02');
        $this->insertLegacyComment('c2', '2026-01-01 00:00:01');
        $this->insertLegacyComment('c1', '2026-01-01 00:00:01');

        $migration = new IssueCommentSequenceMigration($this->connection);
        $migration->run();

        self::assertSame('1', $this->sequenceOf('c1'));
        self::assertSame('2', $this->sequenceOf('c2'));
        self::assertSame('3', $this->sequenceOf('c3'));
        $this->assertSequenceDefault();
        $this->assertIndexes();

        $fresh = $this->insertComment('c4', '2026-01-01 00:00:03');
        self::assertSame('4', $this->sequenceOf($fresh));

        $migration->run();

        self::assertSame('1', $this->sequenceOf('c1'));
        self::assertSame('2', $this->sequenceOf('c2'));
        self::assertSame('3', $this->sequenceOf('c3'));
        self::assertSame('4', $this->sequenceOf($fresh));
        $next = $this->insertComment('c5', '2026-01-01 00:00:04');
        self::assertSame('5', $this->sequenceOf($next));
    }

    private function dropSequenceColumn(): void
    {
        $this->connection->executeStatement('ALTER TABLE issue_comments DROP COLUMN sequence');
        $this->connection->executeStatement('DROP SEQUENCE IF EXISTS issue_comments_sequence_seq');
    }

    private function insertLegacyComment(string $id, string $createdAt): void
    {
        $this->connection->executeStatement(
            'INSERT INTO issue_comments (id, workspace_id, issue_id, author, body, created_at)
             VALUES (:id, :workspaceId, :issueId, :author, :body, :createdAt)',
            [
                'id' => $id,
                'workspaceId' => str_repeat('a', 32),
                'issueId' => str_repeat('b', 32),
                'author' => 'Ken',
                'body' => $id,
                'createdAt' => $createdAt,
            ],
        );
    }

    private function insertComment(string $body, string $createdAt): string
    {
        $id = bin2hex(random_bytes(16));
        $this->connection->executeStatement(
            'INSERT INTO issue_comments (id, workspace_id, issue_id, author, body, created_at)
             VALUES (:id, :workspaceId, :issueId, :author, :body, :createdAt)',
            [
                'id' => $id,
                'workspaceId' => str_repeat('a', 32),
                'issueId' => str_repeat('b', 32),
                'author' => 'Ken',
                'body' => $body,
                'createdAt' => $createdAt,
            ],
        );

        return $id;
    }

    private function sequenceOf(string $id): string
    {
        return (string) $this->connection->fetchOne(
            'SELECT sequence FROM issue_comments WHERE id = :id',
            ['id' => $id],
        );
    }

    private function assertSequenceDefault(): void
    {
        $column = $this->connection->fetchAssociative(
            "SELECT column_default, is_nullable, data_type
             FROM information_schema.columns
             WHERE table_name = 'issue_comments' AND column_name = 'sequence'",
        );

        self::assertIsArray($column);
        self::assertStringContainsString('nextval', (string) $column['column_default']);
        self::assertSame('NO', $column['is_nullable']);
        self::assertSame('bigint', $column['data_type']);
    }

    private function assertIndexes(): void
    {
        foreach (['idx_issue_comments_workspace_created', 'idx_issue_comments_workspace_sequence', 'idx_agents_workspace_name'] as $index) {
            $count = (int) $this->connection->fetchOne(
                'SELECT COUNT(*) FROM pg_indexes WHERE indexname = :index',
                ['index' => $index],
            );
            self::assertSame(1, $count, $index);
        }
    }
}
