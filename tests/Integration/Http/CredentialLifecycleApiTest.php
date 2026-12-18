<?php

declare(strict_types=1);

namespace App\Tests\Integration\Http;

use App\Infrastructure\Persistence\Doctrine\DoctrineEntityManagerFactory;
use App\Tests\Support\TenancyTestApp;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Throwable;

final class CredentialLifecycleApiTest extends TestCase
{
    private TenancyTestApp $app;
    private string $adminToken;
    private string $workspaceId;
    private string $workflowId;
    private string $taskTypeId;
    private string $childTypeId;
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
        $this->taskTypeId = $this->createIssueType('Task', 'task', 1);
        $this->childTypeId = $this->createIssueType('Sub-task', 'sub-task', 2);
        $this->createStatus();
    }

    public function testSourceCreationWithCredentialsPersistsAllAndAuditsCreate(): void
    {
        $workspaceSecret = $this->createCredential('secrets', ['name' => 'workspace-token', 'value' => 'workspace-value']);
        $created = $this->createSourceWithCredentials('app', $workspaceSecret['id'], [
            ['name' => 'read-token', 'value' => 'read-value'],
            ['name' => 'write-token', 'value' => 'write-value'],
        ]);
        $repositoryId = $created['repository']['id'];
        self::assertSame($workspaceSecret['id'], $created['repository']['secretId']);
        self::assertSame(['read-token', 'write-token'], array_column($created['credentials'], 'name'));

        $listed = $this->app->json($this->app->handle($this->app->request(
            'GET',
            $this->workspacePath('repositories/' . $repositoryId . '/credentials'),
            [],
            $this->adminToken,
        )));
        self::assertSame(['read-token', 'write-token'], array_column($listed['credentials'], 'name'));
        foreach ($listed['credentials'] as $credential) {
            self::assertSame('source', $credential['scopeType']);
            self::assertSame($repositoryId, $credential['scopeId']);
            self::assertArrayNotHasKey('value', $credential);
        }

        $audits = $this->auditsForScope('source', $repositoryId);
        self::assertCount(2, $audits);
        self::assertSame(['read-token', 'write-token'], array_column($audits, 'name'));
        self::assertSame(['create', 'create'], array_column($audits, 'action'));
    }

    public function testSourceCreationRollsBackAfterPostValidationFailure(): void
    {
        $workspaceSecret = $this->createCredential('secrets', ['name' => 'workspace-token', 'value' => 'workspace-value']);
        $beforeAudits = $this->auditCount();
        $this->installAuditFailure();
        try {
            $response = $this->app->handle($this->app->request(
                'POST',
                $this->workspacePath('repositories'),
                [
                    'name' => 'atomic',
                    'provider' => 'github',
                    'url' => 'https://github.com/acme/atomic.git',
                    'secretId' => $workspaceSecret['id'],
                    'credentials' => [['name' => 'atomic-token', 'value' => 'atomic-value']],
                ],
                $this->adminToken,
            ));
        } finally {
            $this->removeAuditFailure();
        }
        self::assertSame(500, $response->getStatusCode());
        self::assertSame(0, $this->countWhere('repositories', 'name', 'atomic'));
        self::assertSame(0, $this->countWhere('scoped_credentials', 'name', 'atomic-token'));
        self::assertSame($beforeAudits, $this->auditCount());

        $retry = $this->createSourceWithCredentials('atomic', $workspaceSecret['id'], [
            ['name' => 'atomic-token', 'value' => 'atomic-value'],
        ]);
        self::assertSame('atomic', $retry['repository']['name']);
    }

    public function testDeletingSourceRemovesOnlyItsSourceCredentialsAndKeepsWorkspaceReference(): void
    {
        $workspaceSecret = $this->createCredential('secrets', ['name' => 'workspace-token', 'value' => 'workspace-value']);
        $source = $this->createSourceWithCredentials('first', $workspaceSecret['id'], [
            ['name' => 'first-token', 'value' => 'first-value'],
        ]);
        $sourceId = $source['repository']['id'];
        $other = $this->createSourceWithCredentials('second', null, [
            ['name' => 'second-token', 'value' => 'second-value'],
        ]);
        $otherId = $other['repository']['id'];

        self::assertSame(200, $this->app->handle($this->app->request(
            'DELETE',
            $this->workspacePath('repositories/' . $sourceId),
            [],
            $this->adminToken,
        ))->getStatusCode());

        self::assertSame(0, $this->countWhere('scoped_credentials', 'scope_id', $sourceId));
        self::assertSame(1, $this->countWhere('scoped_credentials', 'scope_id', $otherId));
        $workspaceList = $this->app->json($this->app->handle($this->app->request(
            'GET',
            $this->workspacePath('secrets'),
            [],
            $this->adminToken,
        )));
        self::assertSame([$workspaceSecret['id']], array_column($workspaceList['secrets'], 'id'));

        $reused = $this->createSourceWithCredentials('third', $workspaceSecret['id'], [
            ['name' => 'third-token', 'value' => 'third-value'],
        ]);
        self::assertSame($workspaceSecret['id'], $reused['repository']['secretId']);
        self::assertSame(200, $this->app->handle($this->app->request(
            'GET',
            $this->workspacePath('secrets/' . $workspaceSecret['id']),
            [],
            $this->adminToken,
        ))->getStatusCode());
    }

    public function testSourceCreationValidatesBeforeMutation(): void
    {
        $workspaceSecret = $this->createCredential('secrets', ['name' => 'workspace-token', 'value' => 'workspace-value']);
        $duplicate = $this->app->handle($this->app->request(
            'POST',
            $this->workspacePath('repositories'),
            [
                'name' => 'dupes',
                'provider' => 'github',
                'url' => 'https://github.com/acme/dupes.git',
                'secretId' => $workspaceSecret['id'],
                'credentials' => [
                    ['name' => 'same', 'value' => 'one'],
                    ['name' => 'same', 'value' => 'two'],
                ],
            ],
            $this->adminToken,
        ));
        self::assertSame(409, $duplicate->getStatusCode());
        self::assertSame(0, $this->countWhere('repositories', 'name', 'dupes'));
        self::assertSame(0, $this->countWhere('scoped_credentials', 'name', 'same'));

        $invalid = $this->app->handle($this->app->request(
            'POST',
            $this->workspacePath('repositories'),
            [
                'name' => 'invalid',
                'provider' => 'github',
                'url' => 'https://github.com/acme/invalid.git',
                'credentials' => [['name' => 'empty', 'value' => '']],
            ],
            $this->adminToken,
        ));
        self::assertSame(422, $invalid->getStatusCode());
        self::assertSame(0, $this->countWhere('repositories', 'name', 'invalid'));
        self::assertSame(0, $this->countWhere('scoped_credentials', 'name', 'empty'));
    }

    public function testIssueCredentialsAreIsolatedByExactIssueAndActor(): void
    {
        $root = $this->createIssue('Root');
        $child = $this->createIssue('Child', $this->childTypeId, $root);
        $sibling = $this->createIssue('Sibling', $this->childTypeId, $root);
        $rootCredential = $this->createCredential(
            'issues/' . $root . '/credentials',
            ['name' => 'root-secret', 'value' => 'root-secret-value'],
        );
        $childCredential = $this->createCredential(
            'issues/' . $child . '/credentials',
            ['name' => 'child-secret', 'value' => 'child-secret-value'],
        );

        foreach ([$child, $sibling] as $key) {
            $this->assertCredentialHidden(
                'issues/' . $key . '/credentials/' . $rootCredential['id'],
                'root-secret',
                'root-secret-value',
            );
        }
        $this->assertCredentialHidden(
            'issues/' . $root . '/credentials/' . $childCredential['id'],
            'child-secret',
            'child-secret-value',
        );

        $this->createUser('outsider', 'outsider123', 'Outsider');
        $outsider = $this->app->login('outsider', 'outsider123');
        $denied = $this->app->handle($this->app->request(
            'GET',
            $this->workspacePath('issues/' . $root . '/credentials/' . $rootCredential['id']),
            [],
            $outsider,
        ));
        self::assertSame(404, $denied->getStatusCode());
        self::assertStringNotContainsString('root-secret', (string) $denied->getBody());
        self::assertStringNotContainsString('root-secret-value', (string) $denied->getBody());
    }

    public function testSourceAndIssueCredentialRotationKeepsReferencesUsable(): void
    {
        $workspaceSecret = $this->createCredential('secrets', ['name' => 'workspace-token', 'value' => 'workspace-value']);
        $source = $this->createSourceWithCredentials('rotate', $workspaceSecret['id'], [
            ['name' => 'source-token', 'value' => 'source-value'],
        ]);
        $sourceId = $source['repository']['id'];
        $sourceCredential = $this->listCredentials('repositories/' . $sourceId . '/credentials')[0];

        self::assertSame(200, $this->app->handle($this->app->request(
            'PATCH',
            $this->workspacePath('repositories/' . $sourceId),
            ['secretId' => $sourceCredential['id']],
            $this->adminToken,
        ))->getStatusCode());
        $rotatedSource = $this->app->json($this->app->handle($this->app->request(
            'PATCH',
            $this->workspacePath('repositories/' . $sourceId . '/credentials/' . $sourceCredential['id']),
            ['value' => 'source-rotated'],
            $this->adminToken,
        )));
        self::assertSame($sourceCredential['id'], $rotatedSource['credential']['id']);
        self::assertSame(200, $this->app->handle($this->app->request(
            'PATCH',
            $this->workspacePath('repositories/' . $sourceId),
            ['secretId' => $sourceCredential['id']],
            $this->adminToken,
        ))->getStatusCode());

        $issueKey = $this->createIssue('Rotate issue');
        $issueCredential = $this->createCredential(
            'issues/' . $issueKey . '/credentials',
            ['name' => 'issue-token', 'value' => 'issue-value'],
        );
        $rotatedIssue = $this->app->json($this->app->handle($this->app->request(
            'PATCH',
            $this->workspacePath('issues/' . $issueKey . '/credentials/' . $issueCredential['id']),
            ['value' => 'issue-rotated'],
            $this->adminToken,
        )));
        self::assertSame($issueCredential['id'], $rotatedIssue['credential']['id']);
        $shown = $this->app->json($this->app->handle($this->app->request(
            'GET',
            $this->workspacePath('issues/' . $issueKey . '/credentials/' . $issueCredential['id']),
            [],
            $this->adminToken,
        )));
        self::assertSame($issueCredential['name'], $shown['credential']['name']);
    }

    private function assertCredentialHidden(string $path, string $secretName, string $secretValue): void
    {
        $response = $this->app->handle($this->app->request(
            'GET',
            $this->workspacePath($path),
            [],
            $this->adminToken,
        ));
        self::assertSame(404, $response->getStatusCode());
        self::assertStringNotContainsString($secretName, (string) $response->getBody());
        self::assertStringNotContainsString($secretValue, (string) $response->getBody());
    }

    private function installAuditFailure(): void
    {
        $this->connection->executeStatement(
            "CREATE OR REPLACE FUNCTION fail_credential_audit() RETURNS trigger AS \$\$
             BEGIN RAISE EXCEPTION 'forced credential audit failure'; END; \$\$ LANGUAGE plpgsql",
        );
        $this->connection->executeStatement(
            'CREATE TRIGGER fail_credential_audit_trigger BEFORE INSERT ON credential_audits
             FOR EACH ROW EXECUTE FUNCTION fail_credential_audit()',
        );
    }

    private function removeAuditFailure(): void
    {
        $this->connection->executeStatement('DROP TRIGGER IF EXISTS fail_credential_audit_trigger ON credential_audits');
        $this->connection->executeStatement('DROP FUNCTION IF EXISTS fail_credential_audit()');
    }

    private function auditCount(): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM credential_audits');
    }

    private function countWhere(string $table, string $column, string $value): int
    {
        return (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM ' . $table . ' WHERE ' . $column . ' = :value',
            ['value' => $value],
        );
    }

    /** @return list<array<string, mixed>> */
    private function auditsForScope(string $type, string $ownerId): array
    {
        return $this->connection->fetchAllAssociative(
            'SELECT credential_name AS name, action FROM credential_audits
             WHERE scope_type = :type AND scope_id = :owner ORDER BY credential_name ASC',
            ['type' => $type, 'owner' => $ownerId],
        );
    }

    private function createSourceWithCredentials(string $name, ?string $secretId, array $credentials): array
    {
        $body = [
            'name' => $name,
            'provider' => 'github',
            'url' => 'https://github.com/acme/' . $name . '.git',
            'credentials' => $credentials,
        ];
        if ($secretId !== null) {
            $body['secretId'] = $secretId;
        }

        return $this->app->json($this->app->handle($this->app->request(
            'POST',
            $this->workspacePath('repositories'),
            $body,
            $this->adminToken,
        )), 201);
    }

    /** @return list<array<string, mixed>> */
    private function listCredentials(string $path): array
    {
        $data = $this->app->json($this->app->handle($this->app->request(
            'GET',
            $this->workspacePath($path),
            [],
            $this->adminToken,
        )));

        return $data['credentials'];
    }

    private function createCredential(string $path, array $body): array
    {
        $data = $this->app->json($this->app->handle($this->app->request(
            'POST',
            $this->workspacePath($path),
            $body,
            $this->adminToken,
        )), 201);

        return $data['secret'] ?? $data['credential'];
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

    private function createIssueType(string $name, string $key, int $level): string
    {
        $data = $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/workflows/' . $this->workflowId . '/issue-types',
            ['name' => $name, 'key' => $key, 'level' => $level],
            $this->adminToken,
        )), 201);

        return $data['issueType']['id'];
    }

    private function createStatus(): void
    {
        $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/workflows/' . $this->workflowId . '/statuses',
            ['issueTypeId' => $this->taskTypeId, 'name' => 'Open', 'type' => 'initial'],
            $this->adminToken,
        )), 201);
    }

    private function createIssue(string $summary, ?string $typeId = null, ?string $parent = null): string
    {
        $body = [
            'issueTypeId' => $typeId ?? $this->taskTypeId,
            'summary' => $summary,
            'description' => $summary,
            'fields' => [],
        ];
        if ($parent !== null) {
            $body['parentKey'] = $parent;
        }
        $data = $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/issues',
            $body,
            $this->adminToken,
        )), 201);

        return $data['issue']['key'];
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

    private function workspacePath(string $path): string
    {
        return '/api/workspaces/' . $this->workspaceId . '/' . $path;
    }
}
