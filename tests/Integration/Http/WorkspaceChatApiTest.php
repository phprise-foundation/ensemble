<?php

declare(strict_types=1);

namespace App\Tests\Integration\Http;

use App\Application\ReadConversation;
use App\Application\SendChatMessage;
use App\Infrastructure\Authentication\PasswordAuthenticator;
use App\Infrastructure\Chat\EchoChatAgent;
use App\Infrastructure\Persistence\JsonChatRepository;
use App\Infrastructure\Persistence\JsonFile;
use App\Infrastructure\Persistence\MessageMapper;
use App\Interface\Http\ChatController;
use App\Interface\Http\ChatMessagePresenter;
use App\Interface\Http\JsonResponder;
use App\Tests\Support\TenancyTestApp;
use DateTimeImmutable;
use GuzzleHttp\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Throwable;

final class WorkspaceChatApiTest extends TestCase
{
    private TenancyTestApp $app;
    private string $adminToken;

    protected function setUp(): void
    {
        try {
            $this->app = new TenancyTestApp();
        } catch (Throwable $error) {
            self::markTestSkipped('PostgreSQL test database unavailable: ' . $error->getMessage());
        }
        $this->adminToken = $this->app->login('admin', 'admin1234');
    }

    public function testTwoMembersSeeEachOthersMessages(): void
    {
        $workspace = $this->createWorkspace('Chat', 'CHT');
        $this->createUser('alice', 'alice12345', 'Alice');
        $this->createUser('bob', 'bob1234567', 'Bob');
        $this->addMember($workspace, 'alice', 'member');
        $this->addMember($workspace, 'bob', 'member');
        $alice = $this->app->login('alice', 'alice12345');
        $bob = $this->app->login('bob', 'bob1234567');

        $sent = $this->sendOk($workspace, $alice, 'olá do alice');
        self::assertSame('Alice', $sent['author']);
        $list = $this->listOk($workspace, $bob);
        self::assertCount(1, $list['messages']);
        self::assertSame('olá do alice', $list['messages'][0]['body']);
        $this->sendOk($workspace, $bob, 'olá do bob');

        $aliceList = $this->listOk($workspace, $alice);
        self::assertSame(['olá do alice', 'olá do bob'], array_column($aliceList['messages'], 'body'));
    }

    public function testWorkspacesAreIsolatedForListSendAndCursor(): void
    {
        $alpha = $this->createWorkspace('Alpha', 'ALP');
        $beta = $this->createWorkspace('Beta', 'BET');
        $this->createUser('alice', 'alice12345', 'Alice');
        $this->createUser('bob', 'bob1234567', 'Bob');
        $this->addMember($alpha, 'alice', 'member');
        $this->addMember($beta, 'alice', 'member');
        $this->addMember($alpha, 'bob', 'member');
        $alice = $this->app->login('alice', 'alice12345');
        $bob = $this->app->login('bob', 'bob1234567');

        $alphaMessage = $this->sendOk($alpha, $alice, 'segredo alpha');
        $this->sendOk($beta, $alice, 'segredo beta');

        $alphaList = $this->listOk($alpha, $alice);
        self::assertSame(['segredo alpha'], array_column($alphaList['messages'], 'body'));
        $betaList = $this->listOk($beta, $alice);
        self::assertSame(['segredo beta'], array_column($betaList['messages'], 'body'));

        $cross = $this->app->handle($this->app->request(
            'GET',
            '/api/workspaces/' . $beta . '/chat/messages?' . http_build_query(['before' => $alphaMessage['id']]),
            [],
            $alice,
        ));
        self::assertSame('before', $this->app->json($cross, 422)['field']);

        $foreign = $this->app->handle($this->app->request('GET', '/api/workspaces/' . $beta . '/chat/messages', [], $bob));
        self::assertSame(404, $foreign->getStatusCode());
        $foreignSend = $this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $beta . '/chat/messages',
            ['body' => 'tentativa externa'],
            $bob,
        ));
        self::assertSame(404, $foreignSend->getStatusCode());
        self::assertCount(1, $this->listOk($beta, $alice)['messages']);
    }

    public function testRejectsUnauthenticatedExpiredAndNonMembersWithoutPersisting(): void
    {
        $workspace = $this->createWorkspace('Chat', 'CHT');
        $this->createUser('alice', 'alice12345', 'Alice');
        $this->createUser('bob', 'bob1234567', 'Bob');
        $this->addMember($workspace, 'alice', 'member');
        $alice = $this->app->login('alice', 'alice12345');
        $bob = $this->app->login('bob', 'bob1234567');

        self::assertSame(401, $this->app->handle($this->app->request('GET', $this->path($workspace)))->getStatusCode());
        self::assertSame(401, $this->app->handle($this->app->request(
            'POST',
            $this->path($workspace),
            ['body' => 'sem sessão'],
        ))->getStatusCode());

        $this->app->expireSession($alice);
        self::assertSame(401, $this->app->handle($this->app->request('GET', $this->path($workspace), [], $alice))->getStatusCode());
        self::assertSame(401, $this->app->handle($this->app->request(
            'POST',
            $this->path($workspace),
            ['body' => 'expirada'],
            $alice,
        ))->getStatusCode());
        $alice = $this->app->login('alice', 'alice12345');

        self::assertSame(404, $this->app->handle($this->app->request('GET', $this->path($workspace), [], $bob))->getStatusCode());
        self::assertSame(404, $this->app->handle($this->app->request(
            'POST',
            $this->path($workspace),
            ['body' => 'não membro'],
            $bob,
        ))->getStatusCode());
        self::assertSame(404, $this->app->handle($this->app->request(
            'GET',
            '/api/workspaces/' . str_repeat('f', 32) . '/chat/messages',
            [],
            $alice,
        ))->getStatusCode());

        self::assertSame([], $this->listOk($workspace, $alice)['messages']);
    }

    public function testValidatesAndPreservesBodies(): void
    {
        $workspace = $this->createWorkspace('Chat', 'CHT');
        $this->createUser('alice', 'alice12345', 'Alice');
        $this->addMember($workspace, 'alice', 'member');
        $alice = $this->app->login('alice', 'alice12345');

        $invalidBodies = ['', '   ', "\t\r\n", "\u{00A0}", "\u{2003}", "\u{2028}", str_repeat('a', 1024)];
        foreach ($invalidBodies as $body) {
            $response = $this->app->handle($this->app->request(
                'POST',
                $this->path($workspace),
                ['body' => $body],
                $alice,
            ));
            self::assertSame('body', $this->app->json($response, 422)['field']);
        }
        $missing = $this->app->handle($this->app->request('POST', $this->path($workspace), [], $alice));
        self::assertSame('body', $this->app->json($missing, 422)['field']);
        self::assertSame([], $this->listOk($workspace, $alice)['messages']);

        $accepted = str_repeat("á😀\n", 341);
        $sent = $this->sendOk($workspace, $alice, $accepted);
        self::assertSame($accepted, $sent['body']);
        $list = $this->listOk($workspace, $alice);
        self::assertCount(1, $list['messages']);
        self::assertSame($accepted, $list['messages'][0]['body']);
    }

    public function testPaginatesWithOlderCursorAndStableTieOrder(): void
    {
        $workspace = $this->createWorkspace('Chat', 'CHT');
        $this->createUser('alice', 'alice12345', 'Alice');
        $this->addMember($workspace, 'alice', 'member');
        $alice = $this->app->login('alice', 'alice12345');

        $empty = $this->listOk($workspace, $alice);
        self::assertSame([], $empty['messages']);
        self::assertFalse($empty['hasOlder']);
        self::assertNull($empty['olderCursor']);

        $this->sendRange($workspace, $alice, 1, 5);
        $small = $this->listOk($workspace, $alice);
        self::assertSame($this->bodies(1, 5), array_column($small['messages'], 'body'));
        self::assertFalse($small['hasOlder']);
        self::assertNull($small['olderCursor']);

        $this->sendRange($workspace, $alice, 6, 45);
        $this->app->tieWorkspaceChatTimestamps($workspace);

        $first = $this->listOk($workspace, $alice);
        self::assertSame($this->bodies(26, 45), array_column($first['messages'], 'body'));
        self::assertTrue($first['hasOlder']);
        self::assertSame($first['messages'][0]['id'], $first['olderCursor']);
        self::assertSame(['2026-01-01T00:00:00+00:00'], array_values(array_unique(array_column($first['messages'], 'createdAt'))));

        $second = $this->listOk($workspace, $alice, $first['olderCursor']);
        self::assertSame($this->bodies(6, 25), array_column($second['messages'], 'body'));
        self::assertTrue($second['hasOlder']);
        self::assertSame($second['messages'][0]['id'], $second['olderCursor']);
        self::assertSame(['2026-01-01T00:00:00+00:00'], array_values(array_unique(array_column($second['messages'], 'createdAt'))));

        $third = $this->listOk($workspace, $alice, $second['olderCursor']);
        self::assertSame($this->bodies(1, 5), array_column($third['messages'], 'body'));
        self::assertFalse($third['hasOlder']);
        self::assertNull($third['olderCursor']);
        self::assertSame(['2026-01-01T00:00:00+00:00'], array_values(array_unique(array_column($third['messages'], 'createdAt'))));

        $ids = array_merge(
            array_column($first['messages'], 'id'),
            array_column($second['messages'], 'id'),
            array_column($third['messages'], 'id'),
        );
        self::assertCount(45, array_unique($ids));

        $beforeInvalid = $this->app->handle($this->app->request(
            'GET',
            $this->path($workspace) . '?' . http_build_query(['before' => 'inválido']),
            [],
            $alice,
        ));
        self::assertSame('before', $this->app->json($beforeInvalid, 422)['field']);
    }

    public function testAuthorSnapshotSurvivesRenameAndFallsBackToLogin(): void
    {
        $workspace = $this->createWorkspace('Chat', 'CHT');
        $this->createUser('alice', 'alice12345', 'Alice Original');
        $this->addMember($workspace, 'alice', 'member');
        $alice = $this->app->login('alice', 'alice12345');

        $this->sendOk($workspace, $alice, 'antes do nome novo');
        $this->app->json($this->app->handle($this->app->request(
            'PATCH',
            '/api/me',
            ['displayName' => 'Alice Nova'],
            $alice,
        )));
        $this->sendOk($workspace, $alice, 'depois do nome novo');

        $this->app->json($this->app->handle($this->app->request(
            'PATCH',
            '/api/me',
            ['displayName' => ''],
            $alice,
        )));
        $fallback = $this->sendOk($workspace, $alice, 'sem nome de exibição');

        $authors = array_column($this->listOk($workspace, $alice)['messages'], 'author');
        self::assertSame(['Alice Original', 'Alice Nova', 'alice'], $authors);
        self::assertSame('alice', $fallback['author']);
    }

    public function testTimestampsAreUtcAndClientAuthorAndTimeAreIgnored(): void
    {
        $workspace = $this->createWorkspace('Chat', 'CHT');
        $this->createUser('alice', 'alice12345', 'Alice');
        $this->addMember($workspace, 'alice', 'member');
        $alice = $this->app->login('alice', 'alice12345');

        $message = $this->app->json($this->app->handle($this->app->request(
            'POST',
            $this->path($workspace),
            [
                'body' => 'mensagem',
                'author' => 'Mallory',
                'createdAt' => '1999-12-31T23:59:59-03:00',
            ],
            $alice,
        )), 201)['message'];

        self::assertSame('Alice', $message['author']);
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\+00:00$/', $message['createdAt']);
        $createdAt = new DateTimeImmutable($message['createdAt']);
        self::assertSame('+00:00', $createdAt->format('P'));
        self::assertLessThan(10, abs(time() - $createdAt->getTimestamp()));
    }

    public function testDoesNotMixWithIssuesCommentsHistoryOrCopilotChat(): void
    {
        $workspace = $this->createWorkspace('Chat', 'CHT');
        $this->createUser('alice', 'alice12345', 'Alice');
        $this->addMember($workspace, 'alice', 'member');
        $alice = $this->app->login('alice', 'alice12345');
        $workflow = $this->createWorkflow($workspace);
        $issueType = $this->createIssueType($workspace, $workflow);
        $this->createStatus($workspace, $workflow, $issueType);
        $issue = $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $workspace . '/issues',
            ['issueTypeId' => $issueType, 'summary' => 'Demanda secreta', 'description' => 'Descrição', 'fields' => []],
            $alice,
        )), 201)['issue']['key'];
        $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $workspace . '/issues/' . $issue . '/comments',
            ['body' => 'Comentário da demanda'],
            $alice,
        )), 201);

        $chatMessage = $this->sendOk($workspace, $alice, 'Mensagem do chat do workspace');
        $chatList = $this->listOk($workspace, $alice);
        self::assertSame([$chatMessage['body']], array_column($chatList['messages'], 'body'));

        $comments = $this->app->json($this->app->handle($this->app->request(
            'GET',
            '/api/workspaces/' . $workspace . '/issues/' . $issue . '/comments',
            [],
            $alice,
        )));
        self::assertSame(['Comentário da demanda'], array_column($comments['comments'], 'body'));
        $events = $this->app->json($this->app->handle($this->app->request(
            'GET',
            '/api/workspaces/' . $workspace . '/issues/' . $issue . '/events',
            [],
            $alice,
        )));
        $summaries = array_column($events['events'], 'summary');
        self::assertNotContains('Mensagem do chat do workspace', $summaries);
        self::assertNotContains('Demanda secreta', array_column($chatList['messages'], 'body'));

        $file = tempnam(sys_get_temp_dir(), 'chat');
        unlink($file);
        try {
            $copilot = $this->copilotController($file);
            $copilot->handle(new ServerRequest(
                'POST',
                '/api/chat',
                ['Authorization' => 'Bearer secret', 'Content-Type' => 'application/json'],
                (string) json_encode(['message' => 'Mensagem do copilot']),
            ));
            $copilotHistory = $copilot->handle(new ServerRequest(
                'GET',
                '/api/chat',
                ['Authorization' => 'Bearer secret'],
            ));
            $copilotBodies = array_column($this->decode($copilotHistory)['messages'], 'body');
            self::assertContains('Mensagem do copilot', $copilotBodies);
            self::assertNotContains('Mensagem do chat do workspace', $copilotBodies);
            $workspaceBodies = array_column($this->listOk($workspace, $alice)['messages'], 'body');
            self::assertNotContains('Mensagem do copilot', $workspaceBodies);
        } finally {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }

    private function path(string $workspaceId): string
    {
        return '/api/workspaces/' . $workspaceId . '/chat/messages';
    }

    /** @param array<string, mixed> $extra */
    private function send(string $workspaceId, string $token, string $body, array $extra = []): ResponseInterface
    {
        return $this->app->handle($this->app->request(
            'POST',
            $this->path($workspaceId),
            ['body' => $body] + $extra,
            $token,
        ));
    }

    /** @return array<string, mixed> */
    private function sendOk(string $workspaceId, string $token, string $body): array
    {
        /** @var array<string, mixed> $message */
        $message = $this->app->json($this->send($workspaceId, $token, $body), 201)['message'];

        return $message;
    }

    /** @return array<string, mixed> */
    private function listOk(string $workspaceId, string $token, ?string $before = null): array
    {
        $path = $this->path($workspaceId);
        if ($before !== null) {
            $path .= '?' . http_build_query(['before' => $before]);
        }

        return $this->app->json($this->app->handle($this->app->request('GET', $path, [], $token)));
    }

    private function sendRange(string $workspaceId, string $token, int $from, int $to): void
    {
        foreach (range($from, $to) as $number) {
            $this->sendOk($workspaceId, $token, sprintf('mensagem-%02d', $number));
        }
    }

    /** @return list<string> */
    private function bodies(int $from, int $to): array
    {
        return array_map(
            static fn(int $number): string => sprintf('mensagem-%02d', $number),
            range($from, $to),
        );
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

    private function addMember(string $workspaceId, string $login, string $role): void
    {
        $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $workspaceId . '/members',
            ['login' => $login, 'role' => $role],
            $this->adminToken,
        )));
    }

    private function createWorkflow(string $workspaceId): string
    {
        $data = $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $workspaceId . '/workflows',
            ['name' => 'Standard', 'key' => 'standard'],
            $this->adminToken,
        )), 201);

        return $data['workflow']['id'];
    }

    private function createIssueType(string $workspaceId, string $workflowId): string
    {
        $data = $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $workspaceId . '/workflows/' . $workflowId . '/issue-types',
            ['name' => 'Task', 'key' => 'task', 'level' => 1],
            $this->adminToken,
        )), 201);

        return $data['issueType']['id'];
    }

    private function createStatus(string $workspaceId, string $workflowId, string $issueTypeId): void
    {
        $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $workspaceId . '/workflows/' . $workflowId . '/statuses',
            ['issueTypeId' => $issueTypeId, 'name' => 'Refining', 'type' => 'initial'],
            $this->adminToken,
        )), 201);
    }

    private function copilotController(string $file): ChatController
    {
        $repository = new JsonChatRepository(new JsonFile($file), new MessageMapper());

        return new ChatController(
            new PasswordAuthenticator('secret'),
            new ReadConversation($repository),
            new SendChatMessage($repository, new EchoChatAgent()),
            new ChatMessagePresenter(),
            new JsonResponder(),
        );
    }

    /** @return array<array-key, mixed> */
    private function decode(ResponseInterface $response): array
    {
        /** @var array<array-key, mixed> $data */
        $data = json_decode((string) $response->getBody(), true);

        return is_array($data) ? $data : [];
    }
}
