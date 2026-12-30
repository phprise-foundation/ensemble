<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine;

use Doctrine\DBAL\Connection;

final readonly class PrivacyModeMigration
{
    public function __construct(private Connection $connection)
    {
    }

    public function run(): void
    {
        $this->connection->executeStatement(
            "UPDATE repositories SET privacy_mode = 'default' WHERE privacy_mode IS NULL OR privacy_mode = ''",
        );
        $this->connection->executeStatement(
            "UPDATE workdirs SET privacy_mode = 'default' WHERE privacy_mode IS NULL",
        );
    }
}
