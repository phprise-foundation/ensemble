<?php

declare(strict_types=1);

namespace App\Tests\Integration\Http;

use App\Tests\Support\TenancyTestApp;
use PHPUnit\Framework\TestCase;
use Throwable;

final class IssueTypeColorApiTest extends TestCase
{
    private const INVALID_MESSAGE = 'Issue type color is not a usable color; use a hexadecimal color such as #57d9a3.';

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
        $this->workspaceId = $this->createWorkspace('Alpha', 'ALP');
    }

    public function testTwoTypesInOneWorkflowGetUsableDifferentColors(): void
    {
        $workflow = $this->createWorkflow('Delivery', 'delivery');
        $first = $this->show($this->createIssueType($workflow, 'Task', 'task'));
        $second = $this->show($this->createIssueType($workflow, 'Bug', 'bug'));

        self::assertMatchesRegularExpression('/^#[0-9a-f]{6}$/', $first['color']);
        self::assertMatchesRegularExpression('/^#[0-9a-f]{6}$/', $second['color']);
        self::assertNotSame($first['color'], $second['color']);
    }

    public function testPatchSavesTheColorAndGetReturnsIt(): void
    {
        $workflow = $this->createWorkflow('Delivery', 'delivery');
        $issueType = $this->createIssueType($workflow, 'Task', 'task');

        $patched = $this->patch($issueType, ['color' => '#ABCDEF']);

        self::assertSame('#abcdef', $patched['color']);
        self::assertSame('#abcdef', $this->show($issueType)['color']);
    }

    public function testSameTypeInTwoWorkflowsKeepsIndependentColors(): void
    {
        $firstWorkflow = $this->createWorkflow('Delivery', 'delivery');
        $secondWorkflow = $this->createWorkflow('Support', 'support');
        $first = $this->createIssueType($firstWorkflow, 'Task', 'task');
        $second = $this->createIssueType($secondWorkflow, 'Task', 'task');

        $this->patch($first, ['color' => '#112233']);

        self::assertSame('#112233', $this->show($first)['color']);
        self::assertNotSame('#112233', $this->show($second)['color']);
    }

    public function testMemberCannotRecolorAndTheColorDoesNotChange(): void
    {
        $workflow = $this->createWorkflow('Delivery', 'delivery');
        $issueType = $this->createIssueType($workflow, 'Task', 'task');
        $original = $this->show($issueType)['color'];
        $member = $this->createMember();

        $response = $this->app->handle($this->app->request(
            'PATCH',
            '/api/workspaces/' . $this->workspaceId . '/issue-types/' . $issueType,
            ['color' => 'blue'],
            $member,
        ));

        self::assertSame(403, $response->getStatusCode());
        self::assertSame($original, $this->show($issueType)['color']);
    }

    public function testInvalidColorIsRejectedWithTheColorField(): void
    {
        $workflow = $this->createWorkflow('Delivery', 'delivery');
        $issueType = $this->createIssueType($workflow, 'Task', 'task');
        $original = $this->show($issueType)['color'];

        $response = $this->app->handle($this->app->request(
            'PATCH',
            '/api/workspaces/' . $this->workspaceId . '/issue-types/' . $issueType,
            ['color' => 'blue'],
            $this->adminToken,
        ));

        self::assertSame(422, $response->getStatusCode());
        $body = $this->app->json($response, 422);
        self::assertSame('color', $body['field']);
        self::assertSame(self::INVALID_MESSAGE, $body['error']);
        self::assertSame($original, $this->show($issueType)['color']);
    }

    public function testSeededWorkspaceHasColors(): void
    {
        $snapshot = $this->app->json($this->app->handle($this->app->request(
            'GET',
            '/api/workspaces/' . $this->workspaceId . '/snapshot',
            [],
            $this->adminToken,
        )));

        self::assertNotSame([], $snapshot['issueTypes']);
        foreach ($snapshot['issueTypes'] as $issueType) {
            self::assertMatchesRegularExpression('/^#[0-9a-f]{6}$/', $issueType['color']);
        }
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

    private function createIssueType(string $workflowId, string $name, string $key): string
    {
        $data = $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/workflows/' . $workflowId . '/issue-types',
            ['name' => $name, 'key' => $key],
            $this->adminToken,
        )), 201);

        return $data['issueType']['id'];
    }

    /** @return array<string, mixed> */
    private function show(string $issueType): array
    {
        $data = $this->app->json($this->app->handle($this->app->request(
            'GET',
            '/api/workspaces/' . $this->workspaceId . '/issue-types/' . $issueType,
            [],
            $this->adminToken,
        )));

        return $data['issueType'];
    }

    /**
     * @param array<string, mixed> $body
     * @return array<string, mixed>
     */
    private function patch(string $issueType, array $body): array
    {
        $data = $this->app->json($this->app->handle($this->app->request(
            'PATCH',
            '/api/workspaces/' . $this->workspaceId . '/issue-types/' . $issueType,
            $body,
            $this->adminToken,
        )));

        return $data['issueType'];
    }

    private function createMember(): string
    {
        $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/users',
            ['login' => 'bob', 'password' => 'bob12345', 'displayName' => 'Bob'],
            $this->adminToken,
        )), 201);
        $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/members',
            ['login' => 'bob', 'role' => 'member'],
            $this->adminToken,
        )));

        return $this->app->login('bob', 'bob12345');
    }
}
