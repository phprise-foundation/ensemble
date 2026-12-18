<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine;

use Doctrine\DBAL\Connection;

/** @psalm-api */
final readonly class CredentialBackfill
{
    public function __construct(private Connection $connection)
    {
    }

    public function run(): void
    {
        (new WorkspaceSecretBackfill($this->connection))->run();
    }
}
