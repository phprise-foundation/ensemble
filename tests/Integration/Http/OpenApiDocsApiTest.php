<?php

declare(strict_types=1);

namespace App\Tests\Integration\Http;

use App\Tests\Support\TenancyTestApp;
use PHPUnit\Framework\TestCase;
use Throwable;

final class OpenApiDocsApiTest extends TestCase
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

    public function testAdminReadsTheOpenApiDocument(): void
    {
        $spec = $this->app->json($this->app->handle(
            $this->app->request('GET', '/api/docs/openapi.json', [], $this->adminToken),
        ));

        self::assertSame('3.1.0', $spec['openapi']);
        self::assertSame('Ensemble API', $spec['info']['title']);
        self::assertArrayHasKey('/api/workspaces/{workspace}/credits/trial', $spec['paths']);
        self::assertSame(
            'trialCredits.add',
            $spec['paths']['/api/workspaces/{workspace}/credits/trial']['post']['operationId'],
        );
        self::assertSame(['bearerAuth' => []], $spec['paths']['/api/docs/openapi.json']['get']['security'][0]);
        $chatPath = '/api/workspaces/{workspace}/chat/messages';
        $chatGet = $spec['paths'][$chatPath]['get'];
        $chatPost = $spec['paths'][$chatPath]['post'];
        self::assertSame('workspaceChat.messages', $chatGet['operationId']);
        self::assertSame('workspaceChat.send', $chatPost['operationId']);
        self::assertSame(['bearerAuth' => []], $chatGet['security'][0]);
        self::assertContains(
            'before',
            array_column($chatGet['parameters'], 'name'),
        );
        self::assertSame(
            '#/components/schemas/WorkspaceChatPage',
            $chatGet['responses']['200']['content']['application/json']['schema']['$ref'],
        );
        self::assertSame(
            ['200', '401', '403', '404', '422'],
            array_keys($chatGet['responses']),
        );
        self::assertSame(
            '#/components/schemas/WorkspaceChatSent',
            $chatPost['responses']['201']['content']['application/json']['schema']['$ref'],
        );
        self::assertSame(
            ['201', '401', '403', '404', '422'],
            array_keys($chatPost['responses']),
        );
        self::assertSame(
            ['messages', 'hasOlder', 'olderCursor'],
            $spec['components']['schemas']['WorkspaceChatPage']['required'],
        );
    }

    public function testOnlyAdminsReadTheOpenApiDocument(): void
    {
        $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/users',
            ['login' => 'member', 'password' => 'member12345', 'displayName' => 'Member'],
            $this->adminToken,
        )), 201);
        $member = $this->app->login('member', 'member12345');

        self::assertSame(403, $this->app->handle(
            $this->app->request('GET', '/api/docs/openapi.json', [], $member),
        )->getStatusCode());
        self::assertSame(401, $this->app->handle(
            $this->app->request('GET', '/api/docs/openapi.json'),
        )->getStatusCode());
    }
}
