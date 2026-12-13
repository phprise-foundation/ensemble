<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine;

use App\Domain\Kanban\CanceledStatus;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;

final readonly class CanceledStatusColorMigration
{
    private const LEGACY_COLORS = ['#36b37e', '#6b7280', '#97a0af'];

    public function __construct(private Connection $connection)
    {
    }

    public function run(): void
    {
        if (!$this->connection->getDatabasePlatform() instanceof PostgreSQLPlatform) {
            return;
        }
        if (!$this->hasStatusesTable()) {
            return;
        }

        $this->connection->executeStatement(
            'UPDATE statuses SET color = :color WHERE key = :key AND LOWER(color) IN (:colors)',
            [
                'color' => CanceledStatus::COLOR,
                'key' => CanceledStatus::KEY,
                'colors' => self::LEGACY_COLORS,
            ],
            ['colors' => ArrayParameterType::STRING],
        );
    }

    private function hasStatusesTable(): bool
    {
        return $this->connection->fetchOne(
            "SELECT 1 FROM information_schema.tables WHERE table_name = 'statuses'",
        ) !== false;
    }
}
