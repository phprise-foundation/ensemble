<?php

declare(strict_types=1);

namespace App\Tests\Integration\Persistence;

use App\Infrastructure\Persistence\Doctrine\DoctrineEntityManagerFactory;
use App\Infrastructure\Persistence\Doctrine\IssueTypeColorBackfill;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Throwable;

final class IssueTypeColorBackfillTest extends TestCase
{
    private Connection $connection;

    protected function setUp(): void
    {
        try {
            $entityManager = DoctrineEntityManagerFactory::fromEnvironment(true)->recreateSchema();
        } catch (Throwable $error) {
            self::markTestSkipped('PostgreSQL test database unavailable: ' . $error->getMessage());
        }
        $this->connection = $entityManager->getConnection();
    }

    public function testFillsOnlyNullColorsWithoutOverwritingCustomOnes(): void
    {
        $this->insert('aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa', 'Alpha', 0, null);
        $this->insert('bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb', 'Beta', 1, null);
        $this->insert('cccccccccccccccccccccccccccccccc', 'Gamma', 2, null);
        $this->insert('dddddddddddddddddddddddddddddddd', 'Delta', 3, '#123456');
        $this->insert('eeeeeeeeeeeeeeeeeeeeeeeeeeeeeeee', 'Alpha', 0, null, 'workflow-b');

        (new IssueTypeColorBackfill($this->connection))->run();

        $colors = $this->colors();
        self::assertCount(5, array_filter($colors, static fn(?string $color): bool => $color !== null));
        foreach ($colors as $color) {
            self::assertMatchesRegularExpression('/^#[0-9a-f]{6}$/', (string) $color);
        }
        self::assertSame('#123456', $colors['dddddddddddddddddddddddddddddddd']);
        self::assertCount(
            3,
            array_unique([
                $colors['aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa'],
                $colors['bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb'],
                $colors['cccccccccccccccccccccccccccccccc'],
            ]),
        );
        self::assertSame($colors['aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa'], $colors['eeeeeeeeeeeeeeeeeeeeeeeeeeeeeeee']);
    }

    public function testRunningTwiceProducesTheSameColors(): void
    {
        $this->insert('aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa', 'Alpha', 0, null);
        $this->insert('bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb', 'Beta', 1, null);
        $this->insert('cccccccccccccccccccccccccccccccc', 'Gamma', 2, '#abcdef');
        $backfill = new IssueTypeColorBackfill($this->connection);

        $backfill->run();
        $first = $this->colors();
        $backfill->run();

        self::assertSame($first, $this->colors());
    }

    private function insert(string $id, string $name, int $position, ?string $color, string $workflowId = 'workflow-a'): void
    {
        $this->connection->executeStatement(
            'INSERT INTO issue_types (id, workspace_id, workflow_id, key, name, level, position, color, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, 1, ?, ?, now(), now())',
            [
                $id,
                '11111111111111111111111111111111',
                $workflowId,
                strtolower($name),
                $name,
                $position,
                $color,
            ],
        );
    }

    /** @return array<string, string|null> */
    private function colors(): array
    {
        $rows = $this->connection->fetchAllAssociative('SELECT id, color FROM issue_types');

        return array_column($rows, 'color', 'id');
    }
}
