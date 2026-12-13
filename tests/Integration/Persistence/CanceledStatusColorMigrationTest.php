<?php

declare(strict_types=1);

namespace App\Tests\Integration\Persistence;

use App\Infrastructure\Persistence\Doctrine\DoctrineEntityManagerFactory;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Throwable;

final class CanceledStatusColorMigrationTest extends TestCase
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

    public function testReplacesLegacyCanceledColorsAndKeepsCustomOnes(): void
    {
        $green = $this->insertStatus('canceled', '#36b37e');
        $muted = $this->insertStatus('canceled', '#6b7280');
        $gray = $this->insertStatus('canceled', '#97a0af');
        $custom = $this->insertStatus('canceled', '#123456');
        $done = $this->insertStatus('done', '#36b37e');

        $this->factory->migrateCanceledStatusColor();

        self::assertSame('#e5484d', $this->colorOf($green));
        self::assertSame('#e5484d', $this->colorOf($muted));
        self::assertSame('#e5484d', $this->colorOf($gray));
        self::assertSame('#123456', $this->colorOf($custom));
        self::assertSame('#36b37e', $this->colorOf($done));
    }

    public function testSecondRunIsANoOp(): void
    {
        $legacy = $this->insertStatus('canceled', '#97a0af');
        $custom = $this->insertStatus('canceled', '#123456');

        $this->factory->migrateCanceledStatusColor();
        $this->factory->migrateCanceledStatusColor();

        self::assertSame('#e5484d', $this->colorOf($legacy));
        self::assertSame('#123456', $this->colorOf($custom));
        self::assertSame(1, $this->countByColor('#e5484d', 'canceled'));
    }

    private function insertStatus(string $key, string $color): string
    {
        $id = bin2hex(random_bytes(16));
        $this->connection->executeStatement(
            'INSERT INTO statuses (id, workspace_id, workflow_id, key, name, type, color, position, decomposes, archives_on_entry, created_at, updated_at)
             VALUES (:id, :workspaceId, :workflowId, :key, :name, :type, :color, 0, false, false, now(), now())',
            [
                'id' => $id,
                'workspaceId' => bin2hex(random_bytes(16)),
                'workflowId' => bin2hex(random_bytes(16)),
                'key' => $key,
                'name' => ucfirst($key),
                'type' => 'final',
                'color' => $color,
            ],
        );

        return $id;
    }

    private function colorOf(string $id): string
    {
        return (string) $this->connection->fetchOne('SELECT color FROM statuses WHERE id = :id', ['id' => $id]);
    }

    private function countByColor(string $color, string $key): int
    {
        return (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM statuses WHERE color = :color AND key = :key',
            ['color' => $color, 'key' => $key],
        );
    }
}
