<?php

declare(strict_types=1);

namespace App\Tests\Integration\Http;

use App\Infrastructure\Persistence\Doctrine\DoctrineEntityManagerFactory;
use App\Tests\Support\TenancyTestApp;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Throwable;

final class ConsoleFeedApiTest extends TestCase
{
    private TenancyTestApp $app;
    private Connection $connection;
    private string $adminToken;
    private string $workspaceId;
    private string $workflowId;
    private string $taskTypeId;
    private string $refiningId;
    private string $issueId;
    private string $agentName = 'Ken';

    protected function setUp(): void
    {
        try {
            $this->app = new TenancyTestApp();
            $this->connection = DoctrineEntityManagerFactory::fromEnvironment(true)->create()->getConnection();
        } catch (Throwable $error) {
            self::markTestSkipped('PostgreSQL test database unavailable: ' . $error->getMessage());
        }
        $this->adminToken = $this->app->login('admin', 'admin1234');
        $this->workspaceId = $this->createWorkspace('Alpha', 'ALP');
        $this->workflowId = $this->createWorkflow('Standard', 'standard');
        $this->taskTypeId = $this->createIssueType('Task', 'task');
        $this->refiningId = $this->createStatus('Refining', 'initial');
        $this->issueId = $this->issueIdOf($this->createIssue('Active issue'));
        $teamId = $this->createTeam($this->workspaceId, 'Squad');
        $this->createAgent($this->workspaceId, $teamId, ['name' => $this->agentName, 'active' => false]);
    }

    public function testReturnsEmptyFeedWithZeroCursor(): void
    {
        $feed = $this->feedData();

        self::assertSame([], $feed['comments']);
        self::assertSame('0', $feed['cursor']);
    }

    public function testReturnsFewerThanTenCommentsInAscendingOrder(): void
    {
        $first = $this->addComment(['body' => 'First', 'created_at' => '2026-01-01 00:00:01']);
        $second = $this->addComment(['body' => 'Second', 'created_at' => '2026-01-01 00:00:02']);
        $third = $this->addComment(['body' => 'Third', 'created_at' => '2026-01-01 00:00:03']);

        $feed = $this->feedData();

        self::assertSame(['First', 'Second', 'Third'], array_column($feed['comments'], 'body'));
        self::assertSame($this->agentName, $feed['comments'][0]['author']);
        self::assertSame(['id', 'author', 'body', 'createdAt'], array_keys($feed['comments'][0]));
        self::assertSame($this->sequenceOf($third), $feed['cursor']);
        self::assertContains($first, array_column($feed['comments'], 'id'));
    }

    public function testReturnsTenMostRecentCommentsInAscendingOrderAndAfterZeroReturnsAll(): void
    {
        $ids = $this->addOrderedComments(12);

        $feed = $this->feedData();

        self::assertSame($this->bodies(3, 12), array_column($feed['comments'], 'body'));
        self::assertSame($this->sequenceOf($ids[11]), $feed['cursor']);

        $all = $this->feedData(['after' => '0']);

        self::assertSame($this->bodies(1, 12), array_column($all['comments'], 'body'));
        self::assertSame($this->sequenceOf($ids[11]), $all['cursor']);
    }

    public function testBreaksTimestampTiesByRegistrationSequence(): void
    {
        $ids = [];
        for ($index = 1; $index <= 12; $index++) {
            $ids[] = $this->addComment([
                'body' => 'Comment ' . $index,
                'created_at' => '2026-01-01 00:00:00',
            ]);
        }

        $feed = $this->feedData();

        self::assertSame($this->bodies(3, 12), array_column($feed['comments'], 'body'));
        self::assertSame($this->sequenceOf($ids[11]), $feed['cursor']);
    }

    public function testIncludesCommentsOnArchivedIssues(): void
    {
        $archivedKey = $this->createIssue('Archived issue');
        $archivedId = $this->issueIdOf($archivedKey);
        $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/issues/' . $archivedKey . '/archive',
            [],
            $this->adminToken,
        )));

        $this->addComment(['body' => 'Active comment', 'created_at' => '2026-01-01 00:00:01']);
        $this->addComment([
            'body' => 'Archived comment',
            'created_at' => '2026-01-01 00:00:02',
            'issue_id' => $archivedId,
        ]);

        $feed = $this->feedData();

        self::assertSame(['Active comment', 'Archived comment'], array_column($feed['comments'], 'body'));
    }

    public function testExcludesHumansSystemAndOtherWorkspacesAndIncludesInactiveAgents(): void
    {
        $foreignWorkspace = $this->createWorkspace('Beta', 'BET');
        $foreignTeam = $this->createTeam($foreignWorkspace, 'Outsiders');
        $this->createAgent($foreignWorkspace, $foreignTeam, ['name' => $this->agentName]);
        $this->createAgent($foreignWorkspace, $foreignTeam, ['name' => 'Kaio']);

        $this->addComment(['body' => 'Domestic agent', 'created_at' => '2026-01-01 00:00:01']);
        $this->addComment(['author' => 'admin', 'body' => 'Human', 'created_at' => '2026-01-01 00:00:02']);
        $this->addComment(['author' => 'runner', 'body' => 'System', 'created_at' => '2026-01-01 00:00:03']);
        $this->addComment(['author' => 'Kaio', 'body' => 'Other workspace agent', 'created_at' => '2026-01-01 00:00:04']);
        $this->addComment([
            'workspace_id' => $foreignWorkspace,
            'author' => $this->agentName,
            'body' => 'Foreign comment',
            'created_at' => '2026-01-01 00:00:05',
        ]);

        $feed = $this->feedData();
        $foreignPath = '/api/workspaces/' . $foreignWorkspace . '/console/feed';
        $foreign = $this->app->json($this->app->handle($this->app->request(
            'GET',
            $foreignPath,
            [],
            $this->adminToken,
        )));

        self::assertSame(['Domestic agent'], array_column($feed['comments'], 'body'));
        self::assertSame(['Foreign comment'], array_column($foreign['comments'], 'body'));
    }

    public function testReturnsIncrementalCommentsAfterCursorWithoutDuplicatesOrLimit(): void
    {
        $initialIds = $this->addOrderedComments(2);
        $initial = $this->feedData();
        $initialCursor = $this->sequenceOf($initialIds[1]);
        self::assertSame($initialCursor, $initial['cursor']);

        $newIds = [];
        for ($index = 3; $index <= 14; $index++) {
            $newIds[] = $this->addComment([
                'body' => 'Comment ' . $index,
                'created_at' => sprintf('2026-01-01 00:00:%02d', $index),
            ]);
        }

        $incremental = $this->feedData(['after' => $initialCursor]);

        self::assertSame($this->bodies(3, 14), array_column($incremental['comments'], 'body'));
        self::assertSame($this->sequenceOf($newIds[11]), $incremental['cursor']);

        $empty = $this->feedData(['after' => $incremental['cursor']]);

        self::assertSame([], $empty['comments']);
        self::assertSame($incremental['cursor'], $empty['cursor']);

        $stillEmpty = $this->feedData(['after' => $empty['cursor']]);

        self::assertSame([], $stillEmpty['comments']);
        self::assertSame($incremental['cursor'], $stillEmpty['cursor']);
    }

    public function testRejectsUnauthenticatedRequestsWith401(): void
    {
        $response = $this->feedResponse([], null);

        self::assertSame(401, $response->getStatusCode());
    }

    public function testReturns404ForNonMemberAndMissingWorkspace(): void
    {
        $this->createUser('outsider', 'outsider1234', 'Outsider');
        $outsiderToken = $this->app->login('outsider', 'outsider1234');

        $nonMember = $this->feedResponse([], $outsiderToken);
        $missing = $this->app->handle($this->app->request(
            'GET',
            '/api/workspaces/' . str_repeat('f', 32) . '/console/feed',
            [],
            $this->adminToken,
        ));

        self::assertSame(404, $nonMember->getStatusCode());
        self::assertSame(404, $missing->getStatusCode());
    }

    public function testRejectsInvalidCursorWith422(): void
    {
        foreach (['abc', '-1', '1.5', ''] as $invalid) {
            $response = $this->feedResponse(['after' => $invalid], $this->adminToken);
            self::assertSame(422, $response->getStatusCode());
            $body = $this->app->json($response, 422);
            self::assertSame('after', $body['field']);
            self::assertIsString($body['error']);
        }
    }

    private function feedResponse(array $query, ?string $token): ResponseInterface
    {
        $path = '/api/workspaces/' . $this->workspaceId . '/console/feed';
        if ($query !== []) {
            $path .= '?' . http_build_query($query);
        }

        return $this->app->handle($this->app->request('GET', $path, [], $token));
    }

    /** @return array<string, mixed> */
    private function feedData(array $query = []): array
    {
        return $this->app->json($this->feedResponse($query, $this->adminToken));
    }

    /** @param array<string, mixed> $fields */
    private function addComment(array $fields): string
    {
        $id = bin2hex(random_bytes(16));
        $record = $fields + [
            'id' => $id,
            'workspace_id' => $this->workspaceId,
            'issue_id' => $this->issueId,
            'author' => $this->agentName,
            'body' => 'Body',
            'created_at' => '2026-01-01 00:00:00',
        ];
        $this->connection->insert('issue_comments', $record);

        return $id;
    }

    /** @return list<string> */
    private function addOrderedComments(int $count): array
    {
        $ids = [];
        for ($index = 1; $index <= $count; $index++) {
            $ids[] = $this->addComment([
                'body' => 'Comment ' . $index,
                'created_at' => sprintf('2026-01-01 00:00:%02d', $index),
            ]);
        }

        return $ids;
    }

    /** @return list<string> */
    private function bodies(int $from, int $to): array
    {
        return array_map(
            static fn(int $index): string => 'Comment ' . $index,
            range($from, $to),
        );
    }

    private function sequenceOf(string $id): string
    {
        return (string) $this->connection->fetchOne(
            'SELECT sequence FROM issue_comments WHERE id = :id',
            ['id' => $id],
        );
    }

    private function issueIdOf(string $key): string
    {
        return (string) $this->connection->fetchOne(
            'SELECT id FROM issues WHERE workspace_id = :workspaceId AND key = :key',
            ['workspaceId' => $this->workspaceId, 'key' => $key],
        );
    }

    private function createWorkspace(string $name, string $prefix): string
    {
        $data = $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces',
            ['name' => $name, 'prefix' => $prefix],
            $this->adminToken,
        )), 201);

        return $data['workspace']['id'];
    }

    private function createWorkflow(string $name, string $key): string
    {
        $data = $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/workflows',
            ['name' => $name, 'key' => $key],
            $this->adminToken,
        )), 201);

        return $data['workflow']['id'];
    }

    private function createIssueType(string $name, string $key): string
    {
        $data = $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/workflows/' . $this->workflowId . '/issue-types',
            ['name' => $name, 'key' => $key, 'level' => 1],
            $this->adminToken,
        )), 201);

        return $data['issueType']['id'];
    }

    private function createStatus(string $name, string $type): string
    {
        $data = $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/workflows/' . $this->workflowId . '/statuses',
            ['issueTypeId' => $this->taskTypeId, 'name' => $name, 'type' => $type],
            $this->adminToken,
        )), 201);

        return $data['status']['id'];
    }

    private function createIssue(string $summary): string
    {
        $data = $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/issues',
            [
                'issueTypeId' => $this->taskTypeId,
                'summary' => $summary,
                'description' => 'Description',
                'fields' => [],
            ],
            $this->adminToken,
        )), 201);

        return $data['issue']['key'];
    }

    private function createTeam(string $workspaceId, string $name): string
    {
        $data = $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $workspaceId . '/teams',
            ['name' => $name],
            $this->adminToken,
        )), 201);

        return $data['team']['id'];
    }

    /** @param array<string, mixed> $fields */
    private function createAgent(string $workspaceId, string $teamId, array $fields): void
    {
        $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $workspaceId . '/teams/' . $teamId . '/agents',
            $fields,
            $this->adminToken,
        )), 201);
    }

    private function createUser(string $login, string $password, string $name): void
    {
        $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/users',
            ['login' => $login, 'password' => $password, 'name' => $name],
            $this->adminToken,
        )), 201);
    }
}
