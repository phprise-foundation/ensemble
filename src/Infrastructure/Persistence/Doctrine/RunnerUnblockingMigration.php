<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine;

use Doctrine\DBAL\Connection;

final readonly class RunnerUnblockingMigration
{
    public function __construct(private Connection $connection)
    {
    }

    public function run(): void
    {
        $this->connection->executeStatement(
            'UPDATE runs SET unblocking = TRUE WHERE message = :message',
            ['message' => 'issue unblocked'],
        );
    }
}
