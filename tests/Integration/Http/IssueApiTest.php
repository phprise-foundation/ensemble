<?php

declare(strict_types=1);

namespace App\Tests\Integration\Http;

use App\Tests\Support\TenancyTestApp;
use PHPUnit\Framework\TestCase;
use Throwable;

final class IssueApiTest extends TestCase
{
    private TenancyTestApp $app;
    private string $adminToken;
    private string $workspaceId;
    private string $workflowId;
    private string $taskTypeId;
    private string $refiningId;
    private string $refinedId;
    private string $doneId;

    protected function setUp(): void
    {
        try {
            $this->app = new TenancyTestApp();
        } catch (Throwable $error) {
            self::markTestSkipped('PostgreSQL test database unavailable: ' . $error->getMessage());
        }
        $this->adminToken = $this->app->login('admin', 'admin1234');
        $this->workspaceId = $this->createWorkspace('Alpha', 'ALP');
        $this->workflowId = $this->createWorkflow('Standard', 'standard');
        $this->taskTypeId = $this->createIssueType('Task', 'task');
        $this->refiningId = $this->createStatus($this->taskTypeId, 'Refining', 'initial');
        $this->refinedId = $this->createStatus($this->taskTypeId, 'Refined', 'transitional');
        $this->doneId = $this->createStatus($this->taskTypeId, 'Done', 'final');
        $this->createTransition($this->refiningId, $this->refinedId);
        $this->createTransition($this->refinedId, $this->doneId);
    }

    public function testBlocksAMoveThatExceedsTheStatusWip(): void
    {
        $this->app->json($this->app->handle($this->app->request(
            'PATCH',
            '/api/workspaces/' . $this->workspaceId . '/statuses/' . $this->refinedId,
            ['wipLimit' => 1],
            $this->adminToken,
        )));
        $first = $this->createIssue(['summary' => 'First WIP']);
        $second = $this->createIssue(['summary' => 'Second WIP']);
        $move = function (string $key): \Psr\Http\Message\ResponseInterface {
            return $this->app->handle($this->app->request(
                'POST',
                '/api/workspaces/' . $this->workspaceId . '/issues/' . $key . '/move',
                ['statusId' => $this->refinedId],
                $this->adminToken,
            ));
        };
        self::assertSame(200, $move($first)->getStatusCode());
        $blocked = $move($second);
        self::assertSame(409, $blocked->getStatusCode());
        self::assertStringContainsString('WIP limit', $this->app->json($blocked, 409)['error']);
    }

    public function testSearchesBacklogAndArchivesIssues(): void
    {
        $first = $this->createIssue(['summary' => 'Unique needle in the haystack']);
        $second = $this->createIssue(['summary' => 'Ordinary backlog item']);
        $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/issues/' . $second . '/move',
            ['statusId' => $this->refinedId],
            $this->adminToken,
        )));
        $board = $this->createBoard([], [], [$this->refinedId]);

        $backlog = $this->app->json($this->app->handle($this->app->request(
            'GET',
            '/api/workspaces/' . $this->workspaceId . '/issues?boardId=' . $board . '&scope=backlog',
            [],
            $this->adminToken,
        )));
        self::assertSame([$second], array_column($backlog['issues'], 'key'));

        $search = $this->app->json($this->app->handle($this->app->request(
            'GET',
            '/api/workspaces/' . $this->workspaceId . '/issues?q=needle',
            [],
            $this->adminToken,
        )));
        self::assertSame([$first], array_column($search['issues'], 'key'));

        $archived = $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/issues/' . $first . '/archive',
            [],
            $this->adminToken,
        )));
        self::assertNotNull($archived['issue']['archivedAt']);
        $withoutArchived = $this->app->json($this->app->handle($this->app->request(
            'GET',
            '/api/workspaces/' . $this->workspaceId . '/issues',
            [],
            $this->adminToken,
        )));
        self::assertNotContains($first, array_column($withoutArchived['issues'], 'key'));
        $withArchived = $this->app->json($this->app->handle($this->app->request(
            'GET',
            '/api/workspaces/' . $this->workspaceId . '/issues?includeArchived=1',
            [],
            $this->adminToken,
        )));
        self::assertContains($first, array_column($withArchived['issues'], 'key'));

        $restored = $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/issues/' . $first . '/restore',
            [],
            $this->adminToken,
        )));
        self::assertNull($restored['issue']['archivedAt']);
    }

    public function testCreatesListsUpdatesCommentsAndMovesIssue(): void
    {
        $priority = $this->createField($this->taskTypeId, [
            'label' => 'Priority',
            'key' => 'priority',
            'type' => 'single_select',
            'options' => ['Low', 'High'],
            'required' => true,
        ]);

        $first = $this->createIssue(['summary' => 'First issue', 'fields' => ['priority' => 'High']]);
        $second = $this->createIssue(['summary' => 'Second issue', 'fields' => ['priority' => 'Low']]);
        self::assertSame('ALP-1', $first);
        self::assertSame('ALP-2', $second);

        $list = $this->app->json($this->app->handle($this->app->request(
            'GET',
            '/api/workspaces/' . $this->workspaceId . '/issues',
            [],
            $this->adminToken,
        )));
        self::assertSame([$first, $second], array_column($list['issues'], 'key'));

        $updated = $this->app->json($this->app->handle($this->app->request(
            'PATCH',
            '/api/workspaces/' . $this->workspaceId . '/issues/' . $first,
            ['summary' => 'First issue v2', 'fields' => ['priority' => 'Low']],
            $this->adminToken,
        )));
        self::assertSame('First issue v2', $updated['issue']['summary']);
        self::assertSame(['priority' => 'Low'], $updated['issue']['fields']);

        $comment = $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/issues/' . $first . '/comments',
            ['body' => 'Looking into it.'],
            $this->adminToken,
        )), 201);
        self::assertSame('admin', $comment['comment']['author']);

        $moved = $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/issues/' . $first . '/move',
            ['statusId' => $this->refinedId],
            $this->adminToken,
        )));
        self::assertSame($this->refinedId, $moved['issue']['statusId']);

        $detail = $this->app->json($this->app->handle($this->app->request(
            'GET',
            '/api/workspaces/' . $this->workspaceId . '/issues/' . $first,
            [],
            $this->adminToken,
        )));
        self::assertCount(1, $detail['comments']);
        self::assertCount(4, $detail['history']);
        $types = array_column($detail['history'], 'type');
        sort($types);
        self::assertSame(['comment', 'created', 'status', 'summary'], $types);
        $status = $this->eventOfType($detail['history'], 'status');
        self::assertSame($this->refinedId, $status['toStatusId']);
        self::assertSame('admin', $status['actor']);
        $comment = $this->eventOfType($detail['history'], 'comment');
        self::assertSame('Looking into it.', $comment['summary']);
        self::assertSame('First issue v2', $this->eventOfType($detail['history'], 'summary')['summary']);

        $invalid = $this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/issues/' . $first . '/move',
            ['statusId' => $this->refiningId],
            $this->adminToken,
        ));
        self::assertSame(409, $invalid->getStatusCode());
    }

    public function testMovingAReadyIssueClearsTheMergeFlag(): void
    {
        $issue = $this->createIssue(['summary' => 'Ready to merge']);
        $this->app->json($this->app->handle($this->app->request(
            'PATCH',
            '/api/workspaces/' . $this->workspaceId . '/issues/' . $issue,
            ['readyToMerge' => true],
            $this->adminToken,
        )));
        $moved = $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/issues/' . $issue . '/move',
            ['statusId' => $this->refinedId],
            $this->adminToken,
        )));
        self::assertFalse($moved['issue']['readyToMerge']);
    }

    public function testRequiredAndChoiceFieldsAreValidated(): void
    {
        $this->createField($this->taskTypeId, [
            'label' => 'Priority',
            'key' => 'priority',
            'type' => 'single_select',
            'options' => ['Low', 'High'],
            'required' => true,
        ]);

        $missing = $this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/issues',
            ['issueTypeId' => $this->taskTypeId, 'summary' => 'No priority'],
            $this->adminToken,
        ));
        self::assertSame(422, $missing->getStatusCode());
        self::assertSame('fields.priority', $this->app->json($missing, 422)['field']);

        $invalid = $this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/issues',
            ['issueTypeId' => $this->taskTypeId, 'summary' => 'Bad priority', 'fields' => ['priority' => 'Urgent']],
            $this->adminToken,
        ));
        self::assertSame(422, $invalid->getStatusCode());
    }

    public function testBoardFiltersIssuesByColumnsAndType(): void
    {
        $rfc = $this->createIssueType('RFC', 'rfc');
        $task = $this->createIssue(['summary' => 'Task issue']);
        $rfcIssue = $this->createIssue(['issueTypeId' => $rfc, 'summary' => 'RFC issue']);

        $board = $this->createBoard([$this->taskTypeId], [$this->refiningId]);
        $this->createColumn($board, 'Refining', [$this->refiningId]);

        $all = $this->app->json($this->app->handle($this->app->request(
            'GET',
            '/api/workspaces/' . $this->workspaceId . '/issues?boardId=' . $board,
            [],
            $this->adminToken,
        )));
        self::assertSame([$task], array_column($all['issues'], 'key'));
        self::assertNotContains($rfcIssue, array_column($all['issues'], 'key'));
    }

    public function testMemberCanOperateIssues(): void
    {
        $this->createUser('bob', 'bob12345', 'Bob');
        $this->addMember('bob', 'member');
        $bob = $this->app->login('bob', 'bob12345');

        $issue = $this->createIssue(['summary' => 'Member issue']);
        $response = $this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/issues/' . $issue . '/comments',
            ['body' => 'Member comment'],
            $bob,
        ));

        self::assertSame(201, $response->getStatusCode());
    }

    public function testCrossWorkspaceIssueIsNotFound(): void
    {
        $other = $this->createWorkspace('Beta', 'BET');
        $this->createUser('bob', 'bob12345', 'Bob');
        $this->addMember('bob', 'member');
        $bob = $this->app->login('bob', 'bob12345');

        $response = $this->app->handle($this->app->request(
            'GET',
            '/api/workspaces/' . $other . '/issues/ALP-1',
            [],
            $bob,
        ));
        self::assertSame(404, $response->getStatusCode());
    }

    public function testIssuesKeepRankInsideTheStatusAndCanBeReordered(): void
    {
        $first = $this->createIssue(['summary' => 'First positioned']);
        $second = $this->createIssue(['summary' => 'Second positioned']);
        $third = $this->createIssue(['summary' => 'Third positioned']);

        $byStatus = function (string $statusId): array {
            $data = $this->app->json($this->app->handle($this->app->request(
                'GET',
                '/api/workspaces/' . $this->workspaceId . '/issues',
                [],
                $this->adminToken,
            )));
            $issues = array_values(array_filter(
                $data['issues'],
                static fn(array $issue): bool => $issue['statusId'] === $statusId,
            ));
            usort($issues, static fn(array $left, array $right): int => $left['rank'] <=> $right['rank']);

            return array_map(
                static fn(array $issue): array => [$issue['key'], $issue['rank']],
                $issues,
            );
        };

        self::assertSame([[$first, 1], [$second, 2], [$third, 3]], $byStatus($this->refiningId));

        $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/issues/' . $third . '/move',
            ['statusId' => $this->refiningId, 'position' => 0],
            $this->adminToken,
        )));
        self::assertSame([[$third, 1], [$first, 2], [$second, 3]], $byStatus($this->refiningId));

        $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/issues/' . $first . '/move',
            ['statusId' => $this->refinedId],
            $this->adminToken,
        )));
        self::assertSame([[$third, 1], [$second, 3]], $byStatus($this->refiningId));
        self::assertSame([[$first, 2]], $byStatus($this->refinedId));
    }

    /** @param array<string, mixed> $overrides */
    private function createIssue(array $overrides): string
    {
        $data = $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/issues',
            $overrides + [
                'issueTypeId' => $this->taskTypeId,
                'summary' => 'Issue',
                'description' => 'Description',
                'fields' => [],
            ],
            $this->adminToken,
        )), 201);

        return $data['issue']['key'];
    }

    private function createRepository(string $name): string
    {
        $data = $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/repositories',
            ['name' => $name, 'provider' => 'github', 'url' => 'https://github.com/acme/app.git'],
            $this->adminToken,
        )), 201);

        return $data['repository']['id'];
    }

    /** @return array<string, mixed> */
    private function issueDetail(string $key): array
    {
        return $this->app->json($this->app->handle($this->app->request(
            'GET',
            '/api/workspaces/' . $this->workspaceId . '/issues/' . $key,
            [],
            $this->adminToken,
        )));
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

    public function testFeatInheritsTheStoryWorkdirAndStoryGetsItsOwn(): void
    {
        $repository = $this->createRepository('app');
        $featType = $this->createIssueType('Feat', 'feat', 2);

        $story = $this->createIssue(['summary' => 'Story A', 'repositoryId' => $repository]);
        $feat = $this->createIssue([
            'summary' => 'Feat A',
            'issueTypeId' => $featType,
            'parentKey' => $story,
        ]);
        $otherStory = $this->createIssue(['summary' => 'Story B', 'repositoryId' => $repository]);
        $otherFeat = $this->createIssue([
            'summary' => 'Feat B',
            'issueTypeId' => $featType,
            'parentKey' => $otherStory,
        ]);

        $storyWorkdir = $this->issueDetail($story)['issue']['workdirId'];
        $otherWorkdir = $this->issueDetail($otherStory)['issue']['workdirId'];
        self::assertNotNull($storyWorkdir);
        self::assertNotSame($storyWorkdir, $otherWorkdir);
        self::assertSame($storyWorkdir, $this->issueDetail($feat)['issue']['workdirId']);
        self::assertSame($otherWorkdir, $this->issueDetail($otherFeat)['issue']['workdirId']);
    }

    public function testIssueLevelsChainDownAndStopAtTheDeepest(): void
    {
        $l2TypeId = $this->createIssueType('Sub-issue', 'sub-issue', 2);
        $l3TypeId = $this->createIssueType('Detail', 'detail', 3);

        $l1 = $this->createIssue(['summary' => 'Level 1']);
        $l2 = $this->createIssue(['summary' => 'Level 2', 'issueTypeId' => $l2TypeId, 'parentKey' => $l1]);
        $l3 = $this->createIssue(['summary' => 'Level 3', 'issueTypeId' => $l3TypeId, 'parentKey' => $l2]);
        self::assertSame('ALP-1', $l1);
        self::assertSame('ALP-2', $l2);
        self::assertSame('ALP-3', $l3);

        $sameLevel = $this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/issues',
            ['issueTypeId' => $l2TypeId, 'summary' => 'Wrong depth', 'parentKey' => $l2, 'fields' => []],
            $this->adminToken,
        ));
        self::assertSame(422, $sameLevel->getStatusCode());

        $frontier = $this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/issues',
            ['issueTypeId' => $l3TypeId, 'summary' => 'Too deep', 'parentKey' => $l3, 'fields' => []],
            $this->adminToken,
        ));
        self::assertSame(422, $frontier->getStatusCode());

        $skipped = $this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/issues',
            ['issueTypeId' => $l3TypeId, 'summary' => 'Skipping levels', 'parentKey' => $l1, 'fields' => []],
            $this->adminToken,
        ));
        self::assertSame(422, $skipped->getStatusCode());
    }

    public function testIssueDetailExposesAncestorsAndDirectChildrenOnly(): void
    {
        $l2TypeId = $this->createIssueType('Sub-issue', 'sub-issue', 2);
        $l3TypeId = $this->createIssueType('Detail', 'detail', 3);

        $root = $this->createIssue(['summary' => 'Root']);
        $l2 = $this->createIssue(['summary' => 'Level 2', 'issueTypeId' => $l2TypeId, 'parentKey' => $root]);
        $l3 = $this->createIssue(['summary' => 'Level 3', 'issueTypeId' => $l3TypeId, 'parentKey' => $l2]);

        $rootDetail = $this->issueDetail($root);
        self::assertSame([], $rootDetail['ancestors']);
        self::assertSame([$l2], array_column($rootDetail['children'], 'key'));

        $l2Detail = $this->issueDetail($l2);
        self::assertSame([$root], array_column($l2Detail['ancestors'], 'key'));
        self::assertSame([$l3], array_column($l2Detail['children'], 'key'));

        $l3Detail = $this->issueDetail($l3);
        self::assertSame([$root, $l2], array_column($l3Detail['ancestors'], 'key'));
        self::assertSame([], $l3Detail['children']);
        self::assertSame(
            ['key', 'summary', 'statusId', 'assigneeId', 'archivedAt'],
            array_keys($l3Detail['ancestors'][0]),
        );
    }

    public function testChildrenAreSortedNumericallyAndKeepArchivedAndCanceledState(): void
    {
        $l2TypeId = $this->createIssueType('Sub-issue', 'sub-issue', 2);
        $canceledId = $this->createStatus($this->taskTypeId, 'Canceled', 'final');
        $this->createTransition($this->refiningId, $canceledId);
        $root = $this->createIssue(['summary' => 'Root']);
        $children = [];
        for ($index = 0; $index < 12; $index++) {
            $children[] = $this->createIssue([
                'summary' => 'Child ' . $index,
                'issueTypeId' => $l2TypeId,
                'parentKey' => $root,
            ]);
        }
        $archived = $children[0];
        $canceled = $children[1];
        $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/issues/' . $archived . '/archive',
            [],
            $this->adminToken,
        )));
        $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/issues/' . $canceled . '/move',
            ['statusId' => $canceledId],
            $this->adminToken,
        )));

        $detail = $this->issueDetail($root);
        self::assertSame($children, array_column($detail['children'], 'key'));
        self::assertSame(
            range(2, 13),
            array_map(
                static fn (string $key): int => (int) substr($key, strrpos($key, '-') + 1),
                array_column($detail['children'], 'key'),
            ),
        );
        $references = array_column($detail['children'], null, 'key');
        self::assertNotNull($references[$archived]['archivedAt']);
        self::assertSame($this->refiningId, $references[$archived]['statusId']);
        self::assertSame($canceledId, $references[$canceled]['statusId']);
        self::assertNull($references[$canceled]['archivedAt']);
    }

    private function createIssueType(string $name, string $key, int $level = 1): string
    {
        $data = $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/workflows/' . $this->workflowId . '/issue-types',
            ['name' => $name, 'key' => $key, 'level' => $level],
            $this->adminToken,
        )), 201);

        return $data['issueType']['id'];
    }

    private function createStatus(string $issueTypeId, string $name, string $type): string
    {
        $data = $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/workflows/' . $this->workflowId . '/statuses',
            ['issueTypeId' => $issueTypeId, 'name' => $name, 'type' => $type],
            $this->adminToken,
        )), 201);

        return $data['status']['id'];
    }

    private function createTransition(string $from, string $to): void
    {
        $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/workflows/' . $this->workflowId . '/transitions',
            ['fromStatusId' => $from, 'toStatusId' => $to, 'actor' => 'both'],
            $this->adminToken,
        )), 201);
    }

    /** @param array<string, mixed> $body */
    private function createField(string $issueTypeId, array $body): string
    {
        $data = $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/issue-types/' . $issueTypeId . '/fields',
            $body,
            $this->adminToken,
        )), 201);

        return $data['field']['id'];
    }

    /** @param list<string> $issueTypes @param list<string> $statuses */
    private function createBoard(array $issueTypes, array $statuses, array $backlogStatusIds = []): string
    {
        $data = $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/boards',
            [
                'workflowId' => $this->workflowId,
                'name' => 'Kanban',
                'filterIssueTypeIds' => $issueTypes,
                'filterStatusIds' => $statuses,
                'backlogStatusIds' => $backlogStatusIds,
            ],
            $this->adminToken,
        )), 201);

        return $data['board']['id'];
    }

    /**
     * @param list<array<string, mixed>> $events
     * @return array<string, mixed>
     */
    private function eventOfType(array $events, string $type): array
    {
        foreach ($events as $event) {
            if ($event['type'] === $type) {
                return $event;
            }
        }

        self::fail('No ' . $type . ' event in the history.');
    }

    /** @param list<string> $statuses */
    private function createColumn(string $boardId, string $name, array $statuses): void
    {
        $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/boards/' . $boardId . '/columns',
            ['name' => $name, 'statusIds' => $statuses],
            $this->adminToken,
        )), 201);
    }

    private function createUser(string $login, string $password, string $displayName): string
    {
        $data = $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/users',
            ['login' => $login, 'password' => $password, 'displayName' => $displayName],
            $this->adminToken,
        )), 201);

        return $data['user']['id'];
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
}
