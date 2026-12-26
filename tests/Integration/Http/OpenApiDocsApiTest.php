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
        self::assertSame('workspaceChat.messages', $spec['paths'][$chatPath]['get']['operationId']);
        self::assertSame('workspaceChat.send', $spec['paths'][$chatPath]['post']['operationId']);
        self::assertSame(['bearerAuth' => []], $spec['paths'][$chatPath]['get']['security'][0]);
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
