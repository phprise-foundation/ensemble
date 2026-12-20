<?php

declare(strict_types=1);

namespace App\Tests\Integration\Http;

use App\Tests\Support\TenancyTestApp;
use PHPUnit\Framework\TestCase;
use Throwable;

final class WorkspaceDefaultsApiTest extends TestCase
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
        $created = $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces',
            ['name' => 'Seeded', 'prefix' => 'SED'],
            $this->adminToken,
        )), 201);
        $this->workspaceId = $created['workspace']['id'];
    }

    public function testSeedsTeamRolesProfilesAgentsWorkflowsAndBoards(): void
    {
        $snapshot = $this->snapshot();

        self::assertSame('Shonen Squad', $snapshot['teams'][0]['name']);
        self::assertCount(7, $snapshot['roles']);
        self::assertCount(9, $snapshot['profiles']);
        self::assertCount(9, $snapshot['agents']);
        self::assertCount(3, $snapshot['workflows']);
        self::assertCount(6, $snapshot['issueTypes']);
        self::assertCount(26, $snapshot['statuses']);
        $seededStatuses = array_column($snapshot['statuses'], null, 'key');
        self::assertTrue($seededStatuses['approved']['decomposes'] ?? false);
        self::assertTrue($seededStatuses['delivered']['archivesOnEntry'] ?? false);
        self::assertSame('transitional', $seededStatuses['delivering']['type'] ?? null);
        self::assertCount(2, $snapshot['boards']);

        $statusesPerWorkflow = [];
        foreach ($snapshot['statuses'] as $status) {
            $identity = $status['workflowId'] . '|' . $status['key'];
            self::assertArrayNotHasKey($identity, $statusesPerWorkflow);
            $statusesPerWorkflow[$identity] = true;
        }
        self::assertCount(26, $statusesPerWorkflow);

        $transitionsPerWorkflow = [];
        foreach ($snapshot['transitions'] as $transition) {
            $identity = $transition['workflowId'] . '|' . $transition['from'] . '|' . $transition['to'] . '|' . ($transition['name'] ?? '');
            self::assertArrayNotHasKey($identity, $transitionsPerWorkflow);
            $transitionsPerWorkflow[$identity] = true;
        }

        $roles = array_column($snapshot['roles'], null, 'name');
        self::assertArrayHasKey('Product Owner', $roles);
        self::assertArrayHasKey('Solutions Architect', $roles);
        self::assertArrayHasKey('Systems Architect', $roles);
        self::assertArrayHasKey('Technical Architect', $roles);
        self::assertArrayHasKey('Coder', $roles);
        self::assertArrayHasKey('Quality Assurance', $roles);
        self::assertArrayHasKey('Tech Lead', $roles);

        $profiles = array_column($snapshot['profiles'], null, 'name');
        $goth = $profiles['Goth'];
        self::assertSame(['ears', 'nose', 'tongue', 'lower lip', 'navel', 'clitoris'], $goth['advanced']['physical']['piercings']);
        self::assertSame('157', (string) $goth['advanced']['physical']['height_cm']);
        self::assertSame('47', (string) $goth['advanced']['physical']['weight_kg']);
        self::assertSame('heterochromia', $goth['advanced']['physical']['eyes']);

        $vivy = $this->agent($snapshot, 'Vivy');
        self::assertSame('female', $vivy['gender']);
        self::assertSame(20, $vivy['age']);
        self::assertSame('single', $vivy['maritalStatus']);
        self::assertSame('ens26.1-flash', $vivy['modelId']);
        self::assertSame('en', $vivy['language']);
        self::assertContains('cancel', array_filter(array_column($snapshot['transitions'], 'name')));
        self::assertStringStartsWith('data:image/png;base64,', $vivy['portrait']);

        $canceled = array_filter($snapshot['statuses'], static fn(array $status): bool => $status['name'] === 'Canceled');
        self::assertCount(3, $canceled);
        self::assertSame(['#e5484d'], array_values(array_unique(array_column($canceled, 'color'))));
        foreach (['delivered', 'implemented', 'merged'] as $greenKey) {
            self::assertSame('#36b37e', $seededStatuses[$greenKey]['color'] ?? null);
        }
        $any = array_filter(
            $snapshot['transitions'],
            static fn(array $transition): bool => $transition['fromStatusId'] === '*' || $transition['fromAny'] === true,
        );
        self::assertNotSame([], $any);

        $downstream = $this->board($snapshot, 'downstream');
        self::assertCount(2, $downstream['backlogStatusIds']);
        $publish = array_values(array_filter(
            $snapshot['columns'],
            static fn(array $column): bool => $column['boardId'] === $downstream['id'] && $column['name'] === 'Publish',
        ))[0];
        self::assertCount(5, $publish['statusIds']);
        $hotfixing = array_filter($snapshot['statuses'], static fn(array $status): bool => $status['name'] === 'Hotfixing');
        self::assertCount(1, $hotfixing);
    }

    /** @return array<array-key, mixed> */
    public function testSeedsReworkBuyInAndChildTypeContract(): void
    {
        $snapshot = $this->snapshot();
        $workflows = array_column($snapshot['workflows'], 'id', 'key');
        $types = array_column($snapshot['issueTypes'], 'id', 'key');
        $storyId = $workflows['story-workflow'];
        $epicId = $workflows['epic-workflow'];
        $storyStatuses = array_values(array_filter(
            $snapshot['statuses'],
            static fn(array $status): bool => $status['workflowId'] === $storyId,
        ));
        $storyByKey = array_column($storyStatuses, null, 'key');
        self::assertTrue($storyByKey['rejected']['decomposes']);
        self::assertSame($types['fix'], $storyByKey['rejected']['childIssueTypeId']);
        self::assertSame($types['hotfix'], $storyByKey['hotfixing']['childIssueTypeId']);
        self::assertTrue($storyByKey['hotfixing']['decomposes']);
        $testing = $storyByKey['testing']['id'];
        $rejected = $storyByKey['rejected']['id'];
        $verifying = $storyByKey['verifying']['id'];
        $hotfixing = $storyByKey['hotfixing']['id'];
        $hasTransition = static function (string $from, string $to, ?string $outcome = null) use ($snapshot): bool {
            foreach ($snapshot['transitions'] as $transition) {
                if ($transition['fromStatusId'] === $from && $transition['toStatusId'] === $to && $transition['outcome'] === $outcome) {
                    return true;
                }
            }

            return false;
        };
        self::assertTrue($hasTransition($testing, $rejected, 'test-failed'));
        self::assertTrue($hasTransition($verifying, $hotfixing, 'test-failed'));
        $epicStatuses = array_values(array_filter(
            $snapshot['statuses'],
            static fn(array $status): bool => $status['workflowId'] === $epicId,
        ));
        $epicByKey = array_column($epicStatuses, null, 'key');
        self::assertSame($types['story'], $epicByKey['approved']['childIssueTypeId']);
        $buyIn = array_values(array_filter(
            $snapshot['transitions'],
            static fn(array $transition): bool => $transition['fromStatusId'] === $epicByKey['assessing']['id']
                && $transition['toStatusId'] === $epicByKey['approved']['id'],
        ));
        self::assertCount(1, $buyIn);
        self::assertTrue($buyIn[0]['collectsBudget']);
        self::assertSame('user', $buyIn[0]['actor']);
    }

    private function snapshot(): array
    {
        return $this->app->json($this->app->handle($this->app->request(
            'GET',
            '/api/workspaces/' . $this->workspaceId . '/snapshot',
            [],
            $this->adminToken,
        )));
    }

    /** @param array<array-key, mixed> $snapshot */
    private function agent(array $snapshot, string $name): array
    {
        foreach ($snapshot['agents'] as $agent) {
            if ($agent['name'] === $name) {
                return $agent;
            }
        }

        self::fail('Agent not found: ' . $name);
    }

    /** @param array<array-key, mixed> $snapshot */
    private function board(array $snapshot, string $key): array
    {
        foreach ($snapshot['boards'] as $board) {
            if ($board['key'] === $key) {
                return $board;
            }
        }

        self::fail('Board not found: ' . $key);
    }
}
