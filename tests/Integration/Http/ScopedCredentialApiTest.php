<?php

declare(strict_types=1);

namespace App\Tests\Integration\Http;

use App\Infrastructure\Persistence\Doctrine\DoctrineEntityManagerFactory;
use App\Infrastructure\Persistence\Doctrine\Mapper\CredentialAuditRecordMapper;
use App\Infrastructure\Persistence\Doctrine\Repository\DoctrineCredentialAuditRepository;
use App\Tests\Support\TenancyTestApp;
use PHPUnit\Framework\TestCase;
use Throwable;

final class ScopedCredentialApiTest extends TestCase
{
    private TenancyTestApp $app;
    private string $adminToken;
    private string $workspaceId;
    private string $workflowId;
    private string $taskTypeId;
    private string $childTypeId;

    protected function setUp(): void
    {
        try {
            $this->app = new TenancyTestApp();
        } catch (Throwable $error) {
            self::markTestSkipped('PostgreSQL test database unavailable: ' . $error->getMessage());
        }
        $this->adminToken = $this->app->login('admin', 'admin1234');
        $this->workspaceId = $this->createWorkspace('Alpha', 'ALP');
        $this->workflowId = $this->createWorkflow();
        $this->taskTypeId = $this->createIssueType('Task', 'task', 1);
        $this->childTypeId = $this->createIssueType('Sub-task', 'sub-task', 2);
        $this->createStatus();
    }

    public function testWorkspaceSecretsNeverExposeOrReturnOtherScopes(): void
    {
        $workspaceSecret = $this->createCredential('secrets', ['name' => 'workspace-token', 'value' => 'workspace-value']);
        $repositoryId = $this->createRepository('app');
        $repositoryCredential = $this->createCredential(
            'repositories/' . $repositoryId . '/credentials',
            ['name' => 'source-token', 'value' => 'source-value'],
        );
        $issueKey = $this->createIssue('Issue');
        $issueCredential = $this->createCredential(
            'issues/' . $issueKey . '/credentials',
            ['name' => 'issue-token', 'value' => 'issue-value'],
        );

        $list = $this->app->json($this->app->handle($this->app->request(
            'GET',
            $this->workspacePath('secrets'),
            [],
            $this->adminToken,
        )));
        self::assertSame([$workspaceSecret['id']], array_column($list['secrets'], 'id'));

        foreach ([$repositoryCredential['id'], $issueCredential['id']] as $foreignId) {
            self::assertSame(404, $this->app->handle($this->app->request(
                'GET',
                $this->workspacePath('secrets/' . $foreignId),
                [],
                $this->adminToken,
            ))->getStatusCode());
            self::assertSame(404, $this->app->handle($this->app->request(
                'PATCH',
                $this->workspacePath('secrets/' . $foreignId),
                ['value' => 'changed'],
                $this->adminToken,
            ))->getStatusCode());
            self::assertSame(404, $this->app->handle($this->app->request(
                'DELETE',
                $this->workspacePath('secrets/' . $foreignId),
                [],
                $this->adminToken,
            ))->getStatusCode());
        }
    }

    public function testRepositoryAndIssueCredentialCrudReturnsMetadataOnlyAndRotatesInPlace(): void
    {
        $repositoryId = $this->createRepository('app');
        $issueKey = $this->createIssue('Issue');
        $paths = [
            'repositories/' . $repositoryId . '/credentials',
            'issues/' . $issueKey . '/credentials',
        ];
        foreach ($paths as $path) {
            $created = $this->createCredential($path, ['name' => 'token', 'value' => 'super-secret-value']);
            self::assertArrayNotHasKey('value', $created);
            self::assertArrayNotHasKey('ciphertext', $created);
            self::assertArrayHasKey('scopeType', $created);
            self::assertArrayHasKey('scopeId', $created);
            self::assertArrayHasKey('createdAt', $created);
            self::assertArrayHasKey('updatedAt', $created);
            self::assertStringNotContainsString('super-secret-value', (string) json_encode($created));

            $listed = $this->app->json($this->app->handle($this->app->request(
                'GET',
                $this->workspacePath($path),
                [],
                $this->adminToken,
            )));
            self::assertSame([$created['id']], array_column($listed['credentials'], 'id'));

            $rotated = $this->app->json($this->app->handle($this->app->request(
                'PATCH',
                $this->workspacePath($path . '/' . $created['id']),
                ['value' => 'rotated-secret-value'],
                $this->adminToken,
            )));
            self::assertSame($created['id'], $rotated['credential']['id']);
            self::assertSame($created['name'], $rotated['credential']['name']);
            self::assertSame($created['scopeType'], $rotated['credential']['scopeType']);
            self::assertSame($created['scopeId'], $rotated['credential']['scopeId']);
            self::assertStringNotContainsString('rotated-secret-value', (string) json_encode($rotated));

            $shown = $this->app->json($this->app->handle($this->app->request(
                'GET',
                $this->workspacePath($path . '/' . $created['id']),
                [],
                $this->adminToken,
            )));
            self::assertSame($created['id'], $shown['credential']['id']);
            self::assertArrayNotHasKey('value', $shown['credential']);
            self::assertArrayNotHasKey('ciphertext', $shown['credential']);

            self::assertSame(200, $this->app->handle($this->app->request(
                'DELETE',
                $this->workspacePath($path . '/' . $created['id']),
                [],
                $this->adminToken,
            ))->getStatusCode());
            self::assertSame(404, $this->app->handle($this->app->request(
                'GET',
                $this->workspacePath($path . '/' . $created['id']),
                [],
                $this->adminToken,
            ))->getStatusCode());
        }
    }

    public function testIssueCredentialsAreIsolatedByExactIssueAndWorkspace(): void
    {
        $root = $this->createIssue('Root');
        $child = $this->createIssue('Child', $this->childTypeId, $root);
        $sibling = $this->createIssue('Sibling', $this->childTypeId, $root);
        $credential = $this->createCredential(
            'issues/' . $root . '/credentials',
            ['name' => 'root-token', 'value' => 'root-value'],
        );

        foreach ([$child, $sibling] as $key) {
            $list = $this->app->json($this->app->handle($this->app->request(
                'GET',
                $this->workspacePath('issues/' . $key . '/credentials'),
                [],
                $this->adminToken,
            )));
            self::assertSame([], $list['credentials']);
            self::assertSame(404, $this->app->handle($this->app->request(
                'GET',
                $this->workspacePath('issues/' . $key . '/credentials/' . $credential['id']),
                [],
                $this->adminToken,
            ))->getStatusCode());
        }

        $otherWorkspace = $this->createWorkspace('Beta', 'BET');
        $otherWorkflow = $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $otherWorkspace . '/workflows',
            ['name' => 'Other', 'key' => 'other'],
            $this->adminToken,
        )), 201)['workflow']['id'];
        $otherType = $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $otherWorkspace . '/workflows/' . $otherWorkflow . '/issue-types',
            ['name' => 'Task', 'key' => 'task', 'level' => 1],
            $this->adminToken,
        )), 201)['issueType']['id'];
        $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $otherWorkspace . '/workflows/' . $otherWorkflow . '/statuses',
            ['issueTypeId' => $otherType, 'name' => 'Open', 'type' => 'initial'],
            $this->adminToken,
        )), 201);
        $foreign = $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $otherWorkspace . '/issues',
            ['issueTypeId' => $otherType, 'summary' => 'Foreign', 'description' => 'Foreign'],
            $this->adminToken,
        )), 201)['issue']['key'];
        $response = $this->app->handle($this->app->request(
            'GET',
            '/api/workspaces/' . $otherWorkspace . '/issues/' . $foreign . '/credentials/' . $credential['id'],
            [],
            $this->adminToken,
        ));
        self::assertSame(404, $response->getStatusCode());
    }

    public function testAuthorizationDeniesWithoutLeakingOrAuditingAndIssueMembersCanManageIssueCredentials(): void
    {
        $this->createUser('bob', 'bob12345', 'Bob');
        $this->addMember('bob', 'member');
        $bob = $this->app->login('bob', 'bob12345');
        $workspaceSecret = $this->createCredential('secrets', ['name' => 'token', 'value' => 'secret-value']);
        $repositoryId = $this->createRepository('app');
        $repositoryCredential = $this->createCredential(
            'repositories/' . $repositoryId . '/credentials',
            ['name' => 'token', 'value' => 'secret-value'],
        );
        $issueKey = $this->createIssue('Issue');

        $existing = $this->app->handle($this->app->request(
            'DELETE',
            $this->workspacePath('secrets/' . $workspaceSecret['id']),
            [],
            $bob,
        ));
        $missing = $this->app->handle($this->app->request(
            'DELETE',
            $this->workspacePath('secrets/ffffffffffffffffffffffffffffffff'),
            [],
            $bob,
        ));
        self::assertSame(403, $existing->getStatusCode());
        self::assertSame((string) $existing->getBody(), (string) $missing->getBody());
        self::assertStringNotContainsString('token', (string) $existing->getBody());
        self::assertStringNotContainsString('secret-value', (string) $existing->getBody());
        self::assertSame(403, $this->app->handle($this->app->request(
            'GET',
            $this->workspacePath('repositories/' . $repositoryId . '/credentials/' . $repositoryCredential['id']),
            [],
            $bob,
        ))->getStatusCode());

        $created = $this->createCredential(
            'issues/' . $issueKey . '/credentials',
            ['name' => 'member-token', 'value' => 'member-value'],
            $bob,
        );
        self::assertSame($issueKey, $created['scopeId']);
        self::assertSame(200, $this->app->handle($this->app->request(
            'PATCH',
            $this->workspacePath('issues/' . $issueKey . '/credentials/' . $created['id']),
            ['value' => 'member-rotated'],
            $bob,
        ))->getStatusCode());
        self::assertSame(200, $this->app->handle($this->app->request(
            'DELETE',
            $this->workspacePath('issues/' . $issueKey . '/credentials/' . $created['id']),
            [],
            $bob,
        ))->getStatusCode());

        $audits = $this->audits();
        self::assertCount(5, $audits);
    }

    public function testAuditRecordsMetadataWithoutSecretMaterial(): void
    {
        $repoId = $this->createRepository('app');
        $path = 'repositories/' . $repoId . '/credentials';
        $created = $this->createCredential($path, ['name' => 'audit-token', 'value' => 'audit-secret-value']);
        $this->app->json($this->app->handle($this->app->request(
            'PATCH',
            $this->workspacePath($path . '/' . $created['id']),
            ['value' => 'audit-rotated-value'],
            $this->adminToken,
        )));
        $this->app->json($this->app->handle($this->app->request(
            'DELETE',
            $this->workspacePath($path . '/' . $created['id']),
            [],
            $this->adminToken,
        )));

        $audits = $this->audits();
        self::assertCount(3, $audits);
        self::assertSame(['create', 'rotate', 'delete'], array_map(
            static fn($audit): string => $audit->action()->value,
            $audits,
        ));
        foreach ($audits as $audit) {
            self::assertSame('admin', $audit->actorLogin()->value());
            self::assertSame('source', $audit->scope()->type()->value);
            self::assertSame($repoId, $audit->scope()->ownerId());
            self::assertSame('audit-token', $audit->credentialName()->value());
            self::assertSame($this->workspaceId, $audit->workspaceId()->value());
            self::assertNotNull($audit->createdAt());
        }
        $rows = $this->auditRows();
        self::assertStringNotContainsString('audit-secret-value', (string) json_encode($rows));
        self::assertStringNotContainsString('audit-rotated-value', (string) json_encode($rows));
        self::assertStringNotContainsString('ciphertext', strtolower((string) json_encode(array_keys($rows[0]))));
        self::assertArrayNotHasKey('value', $rows[0]);
    }

    public function testIssueCredentialCannotBeUsedByRepositoryOrProbe(): void
    {
        $repositoryId = $this->createRepository('app');
        $issueKey = $this->createIssue('Issue');
        $issueCredential = $this->createCredential(
            'issues/' . $issueKey . '/credentials',
            ['name' => 'issue-token', 'value' => 'issue-value'],
        );

        $update = $this->app->handle($this->app->request(
            'PATCH',
            $this->workspacePath('repositories/' . $repositoryId),
            ['secretId' => $issueCredential['id']],
            $this->adminToken,
        ));
        self::assertSame(404, $update->getStatusCode());

        $repository = $this->app->handle($this->app->request(
            'POST',
            $this->workspacePath('repositories'),
            [
                'name' => 'other',
                'provider' => 'github',
                'url' => 'https://github.com/acme/other.git',
                'secretId' => $issueCredential['id'],
            ],
            $this->adminToken,
        ));
        self::assertSame(404, $repository->getStatusCode());

        $probe = $this->app->handle($this->app->request(
            'POST',
            $this->workspacePath('repositories/test'),
            [
                'provider' => 'github',
                'url' => 'https://github.com/acme/other.git',
                'secretId' => $issueCredential['id'],
            ],
            $this->adminToken,
        ));
        self::assertSame(422, $probe->getStatusCode());
    }

    private function audits(): array
    {
        $entityManager = DoctrineEntityManagerFactory::fromEnvironment(true)->create();
        $repository = new DoctrineCredentialAuditRepository($entityManager, new CredentialAuditRecordMapper());

        return $repository->all(new \App\Domain\Tenancy\WorkspaceId($this->workspaceId));
    }

    /** @return list<array<string, mixed>> */
    private function auditRows(): array
    {
        return DoctrineEntityManagerFactory::fromEnvironment(true)
            ->create()
            ->getConnection()
            ->fetchAllAssociative('SELECT * FROM credential_audits ORDER BY created_at ASC');
    }

    private function createCredential(string $path, array $body, ?string $token = null): array
    {
        $data = $this->app->json($this->app->handle($this->app->request(
            'POST',
            $this->workspacePath($path),
            $body,
            $token ?? $this->adminToken,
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

    private function createRepository(string $name): string
    {
        $data = $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/repositories',
            [
                'name' => $name,
                'provider' => 'github',
                'url' => 'https://github.com/acme/' . $name . '.git',
            ],
            $this->adminToken,
        )), 201);

        return $data['repository']['id'];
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

    private function addMember(string $login, string $role): void
    {
        $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/members',
            ['login' => $login, 'role' => $role],
            $this->adminToken,
        )));
    }

    private function workspacePath(string $path): string
    {
        return '/api/workspaces/' . $this->workspaceId . '/' . $path;
    }
}
