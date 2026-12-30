<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;

final readonly class DoctrineEntityManagerFactory
{
    public function __construct(private string $databaseUrl, private bool $devMode = true)
    {
    }

    public static function fromEnvironment(bool $test = false): self
    {
        $name = $test ? 'TEST_DATABASE_URL' : 'DATABASE_URL';
        $fallback = $test
            ? 'pgsql://phprise:phprise@127.0.0.1:5432/phprise_test'
            : 'pgsql://phprise:phprise@127.0.0.1:5432/phprise';

        return new self(self::env($name, $fallback), self::env('APP_ENV', 'dev') !== 'production');
    }

    public function create(): EntityManagerInterface
    {
        return $this->build();
    }

    public function createWithSchema(): EntityManagerInterface
    {
        $entityManager = $this->build();
        $connection = $entityManager->getConnection();
        $hadPriority = $this->hasColumn($connection, 'workflows', 'priority');
        $hadWip = $this->hasColumn($connection, 'workflows', 'wip_limit');
        $hadUnblocking = $this->hasColumn($connection, 'runs', 'unblocking');
        $hadChildIssueType = $this->hasColumn($connection, 'statuses', 'child_issue_type_id');
        $hadRepositoryPrivacyMode = $this->hasColumn($connection, 'repositories', 'privacy_mode');
        $hadWorkdirPrivacyMode = $this->hasColumn($connection, 'workdirs', 'privacy_mode');
        (new IssueOrderingMigration($connection))->run();
        (new IssueCommentSequenceMigration($connection))->run();
        $this->schemaTool($entityManager)->updateSchema($this->metadata($entityManager));
        (new IssueCommentSequenceMigration($connection))->run();
        (new WorkspaceChatIndexMigration($connection))->run();
        if (! $hadPriority) {
            (new WorkflowPriorityMigration($connection))->run();
        }
        if (! $hadWip) {
            (new WorkflowWipMigration($connection))->run();
        }
        if (! $hadUnblocking) {
            (new RunnerUnblockingMigration($connection))->run();
        }
        if (! $hadChildIssueType) {
            (new ReworkWorkflowMigration($connection))->run();
        }
        if (! $hadRepositoryPrivacyMode || ! $hadWorkdirPrivacyMode) {
            (new PrivacyModeMigration($connection))->run();
        }
        (new WorkspaceSecretBackfill($connection))->run();

        return $entityManager;
    }

    private function hasColumn(Connection $connection, string $table, string $column): bool
    {
        return (int) $connection->fetchOne(
            'SELECT COUNT(*) FROM information_schema.columns WHERE table_name = :table AND column_name = :column',
            ['table' => $table, 'column' => $column],
        ) > 0;
    }

    public function migrateStatusesToWorkflow(): void
    {
        (new StatusWorkflowMigration($this->build()->getConnection()))->run();
    }

    public function migrateCanceledStatusColor(): void
    {
        (new CanceledStatusColorMigration($this->build()->getConnection()))->run();
    }

    public function migrateWorkspaceSecretsToCredentials(): void
    {
        (new WorkspaceSecretBackfill($this->build()->getConnection()))->run();
    }

    public function recreateSchema(): EntityManagerInterface
    {
        $entityManager = $this->build();
        $tool = $this->schemaTool($entityManager);
        $metadata = $this->metadata($entityManager);
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);
        (new IssueCommentSequenceMigration($entityManager->getConnection()))->run();
        (new WorkspaceChatIndexMigration($entityManager->getConnection()))->run();

        return $entityManager;
    }

    private function build(): EntityManagerInterface
    {
        $config = ORMSetup::createAttributeMetadataConfig([__DIR__ . '/Entity'], $this->devMode);
        $config->enableNativeLazyObjects(true);
        $params = (new DsnParser())->parse($this->databaseUrl);
        $connection = DriverManager::getConnection($params, $config);

        return new EntityManager($connection, $config);
    }

    private function schemaTool(EntityManagerInterface $entityManager): SchemaTool
    {
        return new SchemaTool($entityManager);
    }

    /** @return list<\Doctrine\ORM\Mapping\ClassMetadata> */
    private function metadata(EntityManagerInterface $entityManager): array
    {
        return $entityManager->getMetadataFactory()->getAllMetadata();
    }

    private static function env(string $name, string $fallback): string
    {
        $value = getenv($name);

        return $value === false || $value === '' ? $fallback : $value;
    }
}
