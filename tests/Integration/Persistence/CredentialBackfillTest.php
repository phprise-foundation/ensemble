<?php

declare(strict_types=1);

namespace App\Tests\Integration\Persistence;

use App\Infrastructure\Persistence\Doctrine\CredentialBackfill;
use App\Infrastructure\Persistence\Doctrine\DoctrineEntityManagerFactory;
use App\Infrastructure\Persistence\Doctrine\WorkspaceSecretBackfill;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Throwable;

final class CredentialBackfillTest extends TestCase
{
    private Connection $connection;
    private string $workspaceId = '11111111111111111111111111111111';
    private string $credentialId = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    protected function setUp(): void
    {
        try {
            $entityManager = DoctrineEntityManagerFactory::fromEnvironment(true)->recreateSchema();
        } catch (Throwable $error) {
            self::markTestSkipped('PostgreSQL test database unavailable: ' . $error->getMessage());
        }
        $this->connection = $entityManager->getConnection();
    }

    public function testBackfillsWorkspaceSecretsPreservingIdsAndIsIdempotent(): void
    {
        $this->insertLegacy();
        $backfill = new WorkspaceSecretBackfill($this->connection);

        $backfill->run();
        $first = $this->credentials();
        $backfill->run();
        (new CredentialBackfill($this->connection))->run();

        self::assertSame($first, $this->credentials());
        self::assertCount(1, $first);
        $row = $first[0];
        self::assertSame($this->credentialId, $row['id']);
        self::assertSame($this->workspaceId, $row['workspace_id']);
        self::assertSame('workspace', $row['scope_type']);
        self::assertSame($this->workspaceId, $row['scope_id']);
        self::assertSame('legacy-token', $row['name']);
        self::assertSame('Y2lwaGVydGV4dA==', $row['ciphertext']);
        self::assertSame('2026-01-01 10:00:00', (string) $row['created_at']);
        self::assertSame('2026-01-02 11:30:00', (string) $row['updated_at']);
    }

    private function insertLegacy(): void
    {
        $this->connection->executeStatement(
            "INSERT INTO workspace_secrets (id, workspace_id, name, ciphertext, created_at, updated_at)
             VALUES (:id, :workspaceId, :name, :ciphertext, :createdAt, :updatedAt)",
            [
                'id' => $this->credentialId,
                'workspaceId' => $this->workspaceId,
                'name' => 'legacy-token',
                'ciphertext' => 'Y2lwaGVydGV4dA==',
                'createdAt' => '2026-01-01 10:00:00',
                'updatedAt' => '2026-01-02 11:30:00',
            ],
        );
    }

    /** @return list<array<string, mixed>> */
    private function credentials(): array
    {
        return $this->connection->fetchAllAssociative(
            'SELECT id, workspace_id, scope_type, scope_id, name, ciphertext, created_at, updated_at
             FROM scoped_credentials ORDER BY id',
        );
    }
}
