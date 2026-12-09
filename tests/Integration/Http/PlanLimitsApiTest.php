<?php

declare(strict_types=1);

namespace App\Tests\Integration\Http;

use App\Tests\Support\TenancyTestApp;
use PHPUnit\Framework\TestCase;
use Throwable;

final class PlanLimitsApiTest extends TestCase
{
    private TenancyTestApp $app;
    private string $adminToken;
    private string $workspaceId;

    protected function setUp(): void
    {
        try {
            $this->app = new TenancyTestApp();
        } catch (Throwable $error) {
            self::markTestSkipped('PostgreSQL test database unavailable: ' . $error->getMessage());
        }
        $this->adminToken = $this->app->login('admin', 'admin1234');
        $this->workspaceId = $this->createWorkspace('Limits', 'LIM');
    }

    public function testLimitsWorkspacesPerUser(): void
    {
        $this->createUser('owner1', 'owner12345', 'Owner');
        $this->createWorkspace('Owned 1', 'OW1', 'owner1');

        $trialBlocked = $this->app->handle($this->app->request(
            'POST',
            '/api/workspaces',
            ['name' => 'Owned 2', 'prefix' => 'OW2', 'owner' => 'owner1'],
            $this->adminToken,
        ));
        $this->assertLimit($trialBlocked, 'workspaces per user');

        $this->app->markPaid('owner1');
        for ($index = 2; $index <= 5; $index++) {
            $this->createWorkspace('Owned ' . $index, 'OW' . $index, 'owner1');
        }

        $response = $this->app->handle($this->app->request(
            'POST',
            '/api/workspaces',
            ['name' => 'Owned 6', 'prefix' => 'OW6', 'owner' => 'owner1'],
            $this->adminToken,
        ));

        $this->assertLimit($response, 'workspaces per user');
    }

    public function testOnlyAdminsAssignTheWorkspaceOwner(): void
    {
        $this->createUser('member1', 'member12345', 'Member');
        $this->addMember('member1', 'member');
        $token = $this->app->login('member1', 'member12345');

        $response = $this->app->handle($this->app->request(
            'POST',
            '/api/workspaces',
            ['name' => 'Stolen', 'prefix' => 'STL', 'owner' => 'admin'],
            $token,
        ));

        self::assertSame(403, $response->getStatusCode());
    }

    public function testAdminCanAssignTheOwnerWhenCreatingAWorkspace(): void
    {
        $this->createUser('boss', 'boss123456', 'Boss');
        $workspaceId = $this->createWorkspace('Boss Workspace', 'BOS', 'boss');
        $boss = $this->app->login('boss', 'boss123456');
        $data = $this->app->json($this->app->handle($this->app->request(
            'GET',
            '/api/workspaces',
            [],
            $boss,
        )), 200);
        $workspaces = array_column($data['workspaces'], null, 'id');
        self::assertSame('owner', $workspaces[$workspaceId]['role']);
    }

    public function testCreatesUserWithWorkspaceMembership(): void
    {
        $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/users',
            [
                'login' => 'linked',
                'password' => 'linked12345',
                'displayName' => 'Linked',
                'workspaces' => [['id' => $this->workspaceId, 'role' => 'member']],
            ],
            $this->adminToken,
        )), 201);
        $token = $this->app->login('linked', 'linked12345');
        $data = $this->app->json($this->app->handle($this->app->request(
            'GET',
            '/api/workspaces/' . $this->workspaceId . '/members',
            [],
            $token,
        )), 200);
        $logins = array_column(array_column($data['members'], 'user'), 'login');
        self::assertContains('linked', $logins);
    }

    public function testLimitsMembersPerWorkspace(): void
    {
        for ($index = 1; $index <= 4; $index++) {
            $login = 'member' . $index;
            $this->createUser($login, 'member12345', 'Member ' . $index);
            $this->addMember($login, 'member');
        }
        $this->createUser('member5', 'member12345', 'Member 5');

        $response = $this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/members',
            ['login' => 'member5', 'role' => 'member'],
            $this->adminToken,
        ));

        $this->assertLimit($response, 'members per workspace');
    }

    public function testLimitsBoardsPerWorkspace(): void
    {
        $workflowId = $this->workflowId();
        $this->createBoard($workflowId, 'One', 'one');
        $response = $this->createBoardRequest($workflowId, 'Two', 'two');

        $this->assertLimit($response, 'boards per workspace');
    }

    public function testLimitsWorkflowsPerWorkspace(): void
    {
        $this->createWorkflow('Extra 1', 'extra-1');
        $this->createWorkflow('Extra 2', 'extra-2');
        $response = $this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/workflows',
            ['name' => 'Extra 3', 'key' => 'extra-3'],
            $this->adminToken,
        ));

        $this->assertLimit($response, 'workflows per workspace');
    }

    public function testLimitsIssueTypesPerWorkflow(): void
    {
        $workflowId = $this->createWorkflow('Types', 'types');
        for ($index = 1; $index <= 5; $index++) {
            $this->createIssueType($workflowId, 'Type ' . $index, 'type-' . $index);
        }

        $response = $this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/workflows/' . $workflowId . '/issue-types',
            ['name' => 'Type 6', 'key' => 'type-6', 'level' => 1],
            $this->adminToken,
        ));

        $this->assertLimit($response, 'issue types per workflow');
    }

    public function testLimitsStatusesPerWorkflow(): void
    {
        $workflowId = $this->createWorkflow('Statuses', 'statuses');
        $this->createStatus($workflowId, 'Initial', 'initial');
        for ($index = 1; $index <= 9; $index++) {
            $this->createStatus($workflowId, 'Status ' . $index, 'transitional');
        }

        $response = $this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/workflows/' . $workflowId . '/statuses',
            ['name' => 'Status 10', 'type' => 'transitional'],
            $this->adminToken,
        ));

        $this->assertLimit($response, 'statuses per workflow');
    }

    public function testLimitsTransitionsPerWorkflow(): void
    {
        $workflowId = $this->createWorkflow('Transitions', 'transitions');
        $from = $this->createStatus($workflowId, 'From', 'initial');
        $to = $this->createStatus($workflowId, 'To', 'transitional');
        $actors = ['user', 'agent', 'both'];
        $outcomes = ['out-a', 'out-b', 'out-c', 'out-d', 'out-e', 'out-f', 'out-g'];
        $created = 0;
        foreach ($actors as $actor) {
            foreach ($outcomes as $outcome) {
                if ($created >= 20) {
                    break 2;
                }
                $this->createTransition($workflowId, $from, $to, $actor, $outcome);
                $created++;
            }
        }

        $response = $this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/workflows/' . $workflowId . '/transitions',
            ['fromStatusId' => $from, 'toStatusId' => $to, 'actor' => 'both', 'outcome' => 'limit'],
            $this->adminToken,
        ));

        $this->assertLimit($response, 'transitions per workflow');
    }

    public function testLimitsTeamsPerWorkspace(): void
    {
        $this->createTeam('Extra 1');
        $this->createTeam('Extra 2');
        $response = $this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/teams',
            ['name' => 'Extra 3'],
            $this->adminToken,
        ));

        $this->assertLimit($response, 'teams per workspace');
    }

    public function testLimitsAgentsPerTeam(): void
    {
        $teamId = $this->createTeam('Agents');
        $roleId = $this->createRole($teamId, 'Coder');
        for ($index = 1; $index <= 10; $index++) {
            $this->createAgent($teamId, 'Agent ' . $index, $roleId);
        }

        $response = $this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/teams/' . $teamId . '/agents',
            ['name' => 'Agent 11', 'roleIds' => [$roleId]],
            $this->adminToken,
        ));

        $this->assertLimit($response, 'agents per team');
    }

    public function testLimitsRolesPerTeam(): void
    {
        $teamId = $this->createTeam('Roles');
        for ($index = 1; $index <= 10; $index++) {
            $this->createRole($teamId, 'Role ' . $index);
        }

        $response = $this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/teams/' . $teamId . '/roles',
            ['name' => 'Role 11', 'description' => 'Extra', 'unblock' => false, 'interactive' => false],
            $this->adminToken,
        ));

        $this->assertLimit($response, 'roles per team');
    }

    public function testLimitsProfilesPerTeam(): void
    {
        $teamId = $this->createTeam('Profiles');
        for ($index = 1; $index <= 10; $index++) {
            $this->createProfile($teamId, 'Profile ' . $index);
        }

        $response = $this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/teams/' . $teamId . '/profiles',
            ['name' => 'Profile 11', 'style' => 'concise', 'tone' => 'neutral', 'emojiUsage' => 'Moderate', 'advanced' => []],
            $this->adminToken,
        ));

        $this->assertLimit($response, 'profiles per team');
    }

    public function testLimitsSourcesPerWorkspace(): void
    {
        for ($index = 1; $index <= 10; $index++) {
            $this->createRepository('Source ' . $index);
        }

        $response = $this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/repositories',
            ['name' => 'Source 11', 'provider' => 'github', 'url' => 'https://github.com/acme/app.git'],
            $this->adminToken,
        ));

        $this->assertLimit($response, 'sources per workspace');
    }

    public function testLimitsSecretsPerWorkspace(): void
    {
        for ($index = 1; $index <= 100; $index++) {
            $this->createSecret('SECRET_' . $index);
        }

        $response = $this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/secrets',
            ['name' => 'SECRET_101', 'value' => 'value'],
            $this->adminToken,
        ));

        $this->assertLimit($response, 'secrets per workspace');
    }

    private function assertLimit(\Psr\Http\Message\ResponseInterface $response, string $limit): void
    {
        self::assertSame(409, $response->getStatusCode());
        self::assertSame($limit, $this->app->json($response, 409)['limit']);
    }

    private function createWorkspace(string $name, string $prefix, ?string $owner = null): string
    {
        $body = ['name' => $name, 'prefix' => $prefix];
        if ($owner !== null) {
            $body['owner'] = $owner;
        }
        $data = $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces',
            $body,
            $this->adminToken,
        )), 201);

        return $data['workspace']['id'];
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
        )), 200);
    }

    private function workflowId(): string
    {
        $data = $this->app->json($this->app->handle($this->app->request(
            'GET',
            '/api/workspaces/' . $this->workspaceId . '/workflows',
            [],
            $this->adminToken,
        )));

        return $data['workflows'][0]['id'];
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

    private function createIssueType(string $workflowId, string $name, string $key): void
    {
        $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/workflows/' . $workflowId . '/issue-types',
            ['name' => $name, 'key' => $key, 'level' => 1],
            $this->adminToken,
        )), 201);
    }

    private function createBoard(string $workflowId, string $name, string $key): void
    {
        $this->app->json($this->createBoardRequest($workflowId, $name, $key), 201);
    }

    private function createBoardRequest(string $workflowId, string $name, string $key): \Psr\Http\Message\ResponseInterface
    {
        return $this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/boards',
            ['workflowId' => $workflowId, 'name' => $name, 'key' => $key],
            $this->adminToken,
        ));
    }

    private function createStatus(string $workflowId, string $name, string $type): string
    {
        $data = $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/workflows/' . $workflowId . '/statuses',
            ['name' => $name, 'type' => $type],
            $this->adminToken,
        )), 201);

        return $data['status']['id'];
    }

    private function createTransition(string $workflowId, string $from, string $to, string $actor, string $outcome): void
    {
        $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/workflows/' . $workflowId . '/transitions',
            ['fromStatusId' => $from, 'toStatusId' => $to, 'actor' => $actor, 'outcome' => $outcome],
            $this->adminToken,
        )), 201);
    }

    private function createTeam(string $name): string
    {
        $data = $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/teams',
            ['name' => $name],
            $this->adminToken,
        )), 201);

        return $data['team']['id'];
    }

    private function createRole(string $teamId, string $name): string
    {
        $data = $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/teams/' . $teamId . '/roles',
            ['name' => $name, 'description' => 'Role', 'unblock' => false, 'interactive' => true],
            $this->adminToken,
        )), 201);

        return $data['role']['id'];
    }

    private function createProfile(string $teamId, string $name): void
    {
        $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/teams/' . $teamId . '/profiles',
            ['name' => $name, 'style' => 'concise', 'tone' => 'neutral', 'emojiUsage' => 'Moderate', 'advanced' => []],
            $this->adminToken,
        )), 201);
    }

    private function createAgent(string $teamId, string $name, string $roleId): void
    {
        $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/teams/' . $teamId . '/agents',
            ['name' => $name, 'roleIds' => [$roleId]],
            $this->adminToken,
        )), 201);
    }

    private function createRepository(string $name): void
    {
        $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/repositories',
            ['name' => $name, 'provider' => 'github', 'url' => 'https://github.com/acme/app.git'],
            $this->adminToken,
        )), 201);
    }

    private function createSecret(string $name): void
    {
        $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/secrets',
            ['name' => $name, 'value' => 'value'],
            $this->adminToken,
        )), 201);
    }
}
