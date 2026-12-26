<?php

declare(strict_types=1);

namespace App\Tests\Integration\Persistence;

use App\Infrastructure\Persistence\Doctrine\DoctrineEntityManagerFactory;
use App\Infrastructure\Persistence\Doctrine\ReworkWorkflowMigration;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Throwable;

final class ReworkWorkflowMigrationTest extends TestCase
{
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        try {
            $this->entityManager = DoctrineEntityManagerFactory::fromEnvironment(true)->recreateSchema();
        } catch (Throwable $error) {
            self::markTestSkipped('PostgreSQL test database unavailable: ' . $error->getMessage());
        }
    }

    public function testAddsReworkAndBuyInFlowsIdempotently(): void
    {
        $now = (new DateTimeImmutable())->format('Y-m-d H:i:s');
        $connection = $this->entityManager->getConnection();
        $workspace = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
        $storyWorkflow = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';
        $epicWorkflow = 'cccccccccccccccccccccccccccccccc';
        $insertWorkflow = 'INSERT INTO workflows (id, workspace_id, key, name, priority, wip_limit, created_at, updated_at) VALUES (?, ?, ?, ?, 10, 1, ?, ?)';
        $connection->executeStatement($insertWorkflow, [$storyWorkflow, $workspace, 'story-workflow', 'Story Workflow', $now, $now]);
        $connection->executeStatement($insertWorkflow, [$epicWorkflow, $workspace, 'epic-workflow', 'Epic Workflow', $now, $now]);
        $insertType = 'INSERT INTO issue_types (id, workspace_id, workflow_id, key, name, level, position, color, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, 0, \'#57d9a3\', ?, ?)';
        $connection->executeStatement($insertType, ['10000000000000000000000000000001', $workspace, $storyWorkflow, 'story', 'Story', 1, $now, $now]);
        $connection->executeStatement($insertType, ['10000000000000000000000000000002', $workspace, $storyWorkflow, 'bug', 'Bug', 1, $now, $now]);
        $connection->executeStatement($insertType, ['10000000000000000000000000000003', $workspace, $storyWorkflow, 'feat', 'Feat', 2, $now, $now]);
        $connection->executeStatement($insertType, ['10000000000000000000000000000004', $workspace, $storyWorkflow, 'fix', 'Fix', 2, $now, $now]);
        $connection->executeStatement($insertType, ['10000000000000000000000000000005', $workspace, $storyWorkflow, 'hotfix', 'Hotfix', 2, $now, $now]);
        $connection->executeStatement($insertType, ['10000000000000000000000000000006', $workspace, $epicWorkflow, 'epic', 'Epic', 0, $now, $now]);
        $insertStatus = 'INSERT INTO statuses (id, workspace_id, workflow_id, key, name, type, color, position, decomposes, archives_on_entry, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, \'#4c9aff\', ?, ?, FALSE, ?, ?)';
        $connection->executeStatement($insertStatus, ['20000000000000000000000000000001', $workspace, $storyWorkflow, 'evaluating', 'Evaluating', 'transitional', 1, 1, $now, $now]);
        $connection->executeStatement($insertStatus, ['20000000000000000000000000000002', $workspace, $storyWorkflow, 'testing', 'Testing', 'transitional', 2, 0, $now, $now]);
        $connection->executeStatement($insertStatus, ['20000000000000000000000000000003', $workspace, $storyWorkflow, 'deploying', 'Deploying', 'transitional', 3, 0, $now, $now]);
        $connection->executeStatement($insertStatus, ['20000000000000000000000000000004', $workspace, $storyWorkflow, 'verifying', 'Verifying', 'transitional', 4, 0, $now, $now]);
        $connection->executeStatement($insertStatus, ['20000000000000000000000000000005', $workspace, $storyWorkflow, 'hotfixing', 'Hotfixing', 'transitional', 5, 0, $now, $now]);
        $connection->executeStatement($insertStatus, ['20000000000000000000000000000006', $workspace, $storyWorkflow, 'implemented', 'Implemented', 'final', 6, 0, $now, $now]);
        $connection->executeStatement($insertStatus, ['20000000000000000000000000000007', $workspace, $epicWorkflow, 'assessing', 'Assessing', 'transitional', 1, 0, $now, $now]);
        $connection->executeStatement($insertStatus, ['20000000000000000000000000000008', $workspace, $epicWorkflow, 'approved', 'Approved', 'transitional', 2, 1, $now, $now]);
        $connection->executeStatement($insertStatus, ['20000000000000000000000000000009', $workspace, $epicWorkflow, 'rejected', 'Rejected', 'transitional', 3, 0, $now, $now]);
        $insertTransition = 'INSERT INTO transitions (id, workspace_id, workflow_id, from_status_id, to_status_id, actor, outcome, name, collects_budget, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, NULL, NULL, FALSE, ?, ?)';
        $connection->executeStatement($insertTransition, ['30000000000000000000000000000001', $workspace, $storyWorkflow, '20000000000000000000000000000002', '20000000000000000000000000000003', 'system', $now, $now]);

        $migration = new ReworkWorkflowMigration($connection);
        $migration->run();
        $migration->run();

        $rejected = $connection->fetchAssociative('SELECT * FROM statuses WHERE workflow_id = ? AND key = \'rejected\'', [$storyWorkflow]);
        self::assertNotFalse($rejected);
        self::assertSame(1, (int) $rejected['decomposes']);
        self::assertSame('10000000000000000000000000000004', $rejected['child_issue_type_id']);
        $hotfixing = $connection->fetchAssociative('SELECT * FROM statuses WHERE workflow_id = ? AND key = \'hotfixing\'', [$storyWorkflow]);
        self::assertSame(1, (int) $hotfixing['decomposes']);
        self::assertSame('10000000000000000000000000000005', $hotfixing['child_issue_type_id']);
        $counts = $connection->fetchAssociative('SELECT COUNT(*) AS total FROM statuses WHERE workflow_id = ? AND key = \'rejected\'', [$storyWorkflow]);
        self::assertSame(1, (int) $counts['total']);
        $testingRejected = $connection->fetchAssociative(
            'SELECT * FROM transitions WHERE workflow_id = ? AND from_status_id = ? AND to_status_id = ?',
            [$storyWorkflow, '20000000000000000000000000000002', $rejected['id']],
        );
        self::assertNotFalse($testingRejected);
        self::assertSame('agent', $testingRejected['actor']);
        self::assertSame('test-failed', $testingRejected['outcome']);
        $deployPass = $connection->fetchAssociative(
            'SELECT * FROM transitions WHERE workflow_id = ? AND from_status_id = ? AND to_status_id = ?',
            [$storyWorkflow, '20000000000000000000000000000002', '20000000000000000000000000000003'],
        );
        self::assertSame('agent', $deployPass['actor']);
        self::assertSame('test-passed', $deployPass['outcome']);
        $buyIn = $connection->fetchAssociative(
            'SELECT * FROM transitions WHERE workflow_id = ? AND from_status_id = ? AND to_status_id = ?',
            [$epicWorkflow, '20000000000000000000000000000007', '20000000000000000000000000000008'],
        );
        self::assertSame('user', $buyIn['actor']);
        self::assertSame(1, (int) $buyIn['collects_budget']);
        $approved = $connection->fetchAssociative('SELECT * FROM statuses WHERE id = ?', ['20000000000000000000000000000008']);
        self::assertSame('10000000000000000000000000000001', $approved['child_issue_type_id']);
    }
}
