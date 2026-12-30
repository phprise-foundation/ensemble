<?php

declare(strict_types=1);

namespace App\Tests\Integration\Http;

use App\Infrastructure\Persistence\Doctrine\DoctrineEntityManagerFactory;
use App\Tests\Support\TenancyTestApp;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Throwable;

final class ConsoleHistoryApiTest extends TestCase
{
    private TenancyTestApp $app;
    private string $adminToken;
    private string $workspaceId;
    private string $workflowId;
    private string $issueTypeId;
    private string $issueId;
    private string $issueKey;
    private Connection $connection;

    protected function setUp(): void
    {
        try {
            $this->app = new TenancyTestApp();
        } catch (Throwable $error) {
            self::markTestSkipped('PostgreSQL test database unavailable: ' . $error->getMessage());
        }
        $this->connection = DoctrineEntityManagerFactory::fromEnvironment(true)->create()->getConnection();
        $this->adminToken = $this->app->login('admin', 'admin1234');
        $this->workspaceId = $this->createWorkspace('Alpha', 'ALP');
        $this->workflowId = $this->createWorkflow();
        $this->issueTypeId = $this->createIssueType();
        $this->createStatus();
        $issue = $this->createIssue();
        $this->issueId = $issue['id'];
        $this->issueKey = $issue['key'];
    }

    public function testEmptyHistoryReturnsEmptyPage(): void
    {
        $data = $this->history($this->workspaceId);

        self::assertSame([], $data['messages']);
        self::assertFalse($data['hasOlder']);
        self::assertFalse($data['hasNewer']);
        self::assertNull($data['olderCursor']);
        self::assertNull($data['newerCursor']);
    }

    public function testPaginatesWithStableTiesInBothDirections(): void
    {
        foreach (range(1, 25) as $index) {
            $at = (new \DateTimeImmutable('2026-01-01 00:00:00', new \DateTimeZone('UTC')))
                ->modify('+' . intdiv($index - 1, 3) . ' seconds');
            $this->seedComment($this->workspaceId, $this->issueId, 'a' . $index, 'agent-1', 'Message ' . $index, $at);
        }

        $first = $this->history($this->workspaceId);
        self::assertSame($this->bodies(16, 25), $this->texts($first));
        self::assertSame($this->ats(16, 25), array_column($first['messages'], 'at'));
        self::assertTrue($first['hasOlder']);
        self::assertFalse($first['hasNewer']);
        self::assertNotNull($first['olderCursor']);
        self::assertNotNull($first['newerCursor']);

        $second = $this->history($this->workspaceId, ['before' => $first['olderCursor']]);
        self::assertSame($this->bodies(6, 15), $this->texts($second));
        self::assertTrue($second['hasOlder']);
        self::assertTrue($second['hasNewer']);

        $third = $this->history($this->workspaceId, ['before' => $second['olderCursor']]);
        self::assertSame($this->bodies(1, 5), $this->texts($third));
        self::assertFalse($third['hasOlder']);
        self::assertTrue($third['hasNewer']);

        $newer = $this->history($this->workspaceId, ['after' => $second['olderCursor']]);
        self::assertSame($this->bodies(7, 16), $this->texts($newer));
        self::assertTrue($newer['hasOlder']);
        self::assertTrue($newer['hasNewer']);

        $tieBefore = $this->history($this->workspaceId, ['before' => $second['newerCursor']]);
        self::assertSame($this->bodies(5, 14), $this->texts($tieBefore));
        self::assertTrue($tieBefore['hasOlder']);
        self::assertTrue($tieBefore['hasNewer']);
    }

    public function testExcludesUserCommentsAndIncludesArchivedIssues(): void
    {
        $archivedIssue = $this->createIssueWithSummary('Archived issue');
        $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/issues/' . $archivedIssue['key'] . '/archive',
            [],
            $this->adminToken,
        )));
        $base = new \DateTimeImmutable('2026-01-02 10:00:00', new \DateTimeZone('UTC'));
        $this->seedComment($this->workspaceId, $this->issueId, 'user-comment', 'user', 'Local warning', $base->modify('+3 minutes'));
        $this->seedComment($this->workspaceId, $this->issueId, 'active-agent', 'agent-1', 'Active message', $base->modify('+1 minute'));
        $this->seedComment($this->workspaceId, $archivedIssue['id'], 'archived-agent', 'agent-2', 'Archived message', $base->modify('+2 minutes'));

        $data = $this->history($this->workspaceId);

        self::assertSame(['Active message', 'Archived message'], $this->texts($data));
        self::assertSame(['agent-1', 'agent-2'], array_column($data['messages'], 'actor'));
        self::assertSame(['id', 'actor', 'text', 'at'], array_keys($data['messages'][0]));
    }

    public function testNotFoundIsGenericAndIdentical(): void
    {
        $otherWorkspace = $this->createWorkspace('Beta', 'BET');
        $this->seedComment(
            $this->workspaceId,
            $this->issueId,
            'anchor',
            'agent-1',
            'Anchor',
            new \DateTimeImmutable('2026-01-01 00:00:00', new \DateTimeZone('UTC')),
        );
        $cursor = $this->cursor();
        $nonExistentAnchor = rtrim(strtr(base64_encode((string) json_encode([
            'v' => 1,
            'w' => $this->workspaceId,
            'at' => '2026-01-01T00:00:00Z',
            'seq' => 999999,
        ])), '+/', '-_'), '=');
        $this->createUser('bob', 'bob12345', 'Bob');
        $bob = $this->app->login('bob', 'bob12345');

        $cases = [
            [$this->app->request('GET', '/api/workspaces/' . $this->workspaceId . '/console/history?before=%%%', [], $this->adminToken), 404],
            [$this->app->request('GET', '/api/workspaces/' . $otherWorkspace . '/console/history?before=' . $cursor, [], $this->adminToken), 404],
            [$this->app->request('GET', '/api/workspaces/' . $this->workspaceId . '/console/history?before=' . $nonExistentAnchor, [], $this->adminToken), 404],
            [$this->app->request('GET', '/api/workspaces/' . $this->workspaceId . '/console/history?before=' . $cursor . '&after=' . $cursor, [], $this->adminToken), 404],
            [$this->app->request('GET', '/api/workspaces/' . $this->workspaceId . '/console/history', [], $bob), 404],
            [$this->app->request('GET', '/api/workspaces/' . str_repeat('f', 32) . '/console/history', [], $this->adminToken), 404],
        ];

        $bodies = [];
        foreach ($cases as [$request, $status]) {
            $response = $this->app->handle($request);
            self::assertSame($status, $response->getStatusCode());
            $bodies[] = (string) $response->getBody();
        }
        self::assertSame(['{"error":"not found"}'], array_values(array_unique($bodies)));
        self::assertSame(401, $this->app->handle($this->app->request(
            'GET',
            '/api/workspaces/' . $this->workspaceId . '/console/history',
        ))->getStatusCode());
    }

    /** @param array<string, string> $query */
    private function history(string $workspaceId, array $query = []): array
    {
        $path = '/api/workspaces/' . $workspaceId . '/console/history';
        if ($query !== []) {
            $path .= '?' . http_build_query($query);
        }

        return $this->app->json($this->app->handle($this->app->request('GET', $path, [], $this->adminToken)));
    }

    private function cursor(): string
    {
        $row = $this->connection->fetchAssociative(
            'SELECT seq, created_at FROM issue_comments WHERE workspace_id = :w ORDER BY seq LIMIT 1',
            ['w' => $this->workspaceId],
        );
        self::assertIsArray($row);
        $at = (new \DateTimeImmutable((string) $row['created_at'], new \DateTimeZone('UTC')))->format('Y-m-d\TH:i:s\Z');

        return rtrim(strtr(base64_encode((string) json_encode([
            'v' => 1,
            'w' => $this->workspaceId,
            'at' => $at,
            'seq' => (int) $row['seq'],
        ])), '+/', '-_'), '=');
    }

    private function seedComment(
        string $workspaceId,
        string $issueId,
        string $key,
        string $author,
        string $body,
        \DateTimeImmutable $at,
    ): void {
        $this->connection->executeStatement(
            'INSERT INTO issue_comments (id, workspace_id, issue_id, author, body, created_at)
             VALUES (:id, :workspace, :issue, :author, :body, :at)',
            [
                'id' => substr(hash('sha256', $key), 0, 32),
                'workspace' => $workspaceId,
                'issue' => $issueId,
                'author' => $author,
                'body' => $body,
                'at' => $at->format('Y-m-d H:i:s'),
            ],
        );
    }

    /** @param array<string, mixed> $data @return list<string> */
    private function texts(array $data): array
    {
        return array_column($data['messages'], 'text');
    }

    /** @return list<string> */
    private function bodies(int $from, int $to): array
    {
        return array_map(fn(int $index): string => 'Message ' . $index, range($from, $to));
    }

    /** @return list<string> */
    private function ats(int $from, int $to): array
    {
        return array_map(
            fn(int $index): string => (new \DateTimeImmutable('2026-01-01 00:00:00', new \DateTimeZone('UTC')))
                ->modify('+' . intdiv($index - 1, 3) . ' seconds')
                ->format('Y-m-d\TH:i:s\Z'),
            range($from, $to),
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

    private function createWorkflow(): string
    {
        $data = $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/workflows',
            ['name' => 'Standard', 'key' => 'standard'],
            $this->adminToken,
        )), 201);

        return $data['workflow']['id'];
    }

    private function createIssueType(): string
    {
        $data = $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/workflows/' . $this->workflowId . '/issue-types',
            ['name' => 'Task', 'key' => 'task', 'level' => 1],
            $this->adminToken,
        )), 201);

        return $data['issueType']['id'];
    }

    private function createStatus(): void
    {
        $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/workflows/' . $this->workflowId . '/statuses',
            ['issueTypeId' => $this->issueTypeId, 'name' => 'Refining', 'type' => 'initial'],
            $this->adminToken,
        )), 201);
    }

    /** @return array<string, mixed> */
    private function createIssue(): array
    {
        return $this->createIssueWithSummary('Issue');
    }

    /** @return array<string, mixed> */
    private function createIssueWithSummary(string $summary): array
    {
        $data = $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/issues',
            [
                'issueTypeId' => $this->issueTypeId,
                'summary' => $summary,
                'description' => 'Description',
                'fields' => [],
            ],
            $this->adminToken,
        )), 201);

        return $data['issue'];
    }

    private function createUser(string $login, string $password, string $displayName): void
    {
        $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/users',
            ['login' => $login, 'password' => $password, 'displayName' => $displayName],
            $this->adminToken,
        )), 201);
    }
}
