<?php

declare(strict_types=1);

namespace App\Tests\Integration\Http;

use App\Tests\Support\TenancyTestApp;
use PHPUnit\Framework\TestCase;
use Throwable;

final class ModelApiTest extends TestCase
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

    public function testListsThePublicCatalog(): void
    {
        $response = $this->app->handle($this->app->request('GET', '/api/models', [], $this->adminToken));
        $body = $this->app->json($response);

        self::assertSame('ens26.1-flash', $body['default']);
        self::assertCount(5, $body['models']);
        self::assertSame(
            ['ens26.1-lite', 'ens26.1-flash', 'ens26.1-plus', 'ens26.1-pro', 'ens26.1-max'],
            array_column($body['models'], 'id'),
        );

        $flash = $body['models'][1];
        self::assertSame('Ensemble 26.1 Flash', $flash['name']);
        self::assertEquals(0.01, $flash['pricePerMillion']['cachedInputTokens']);
        self::assertEquals(0.31, $flash['pricePerMillion']['inputTokens']);
        self::assertEquals(1.2, $flash['pricePerMillion']['outputTokens']);
        self::assertSame(64, $flash['limits']['requestsPerMinute']);
        self::assertSame(4_000_000, $flash['limits']['tokensPerMinute']);
        self::assertSame('balanced', $flash['economy']);
        self::assertSame(128_000, $flash['contextWindow']);
        self::assertSame(32_000, $flash['maxOutputTokens']);
        self::assertArrayNotHasKey('dailyBudgetMicros', $flash['limits']);
        self::assertArrayNotHasKey('internal', $flash);
        self::assertArrayNotHasKey('model', $flash);
    }

    public function testRequiresAuthentication(): void
    {
        $response = $this->app->handle($this->app->request('GET', '/api/models'));

        self::assertSame(401, $response->getStatusCode());
    }
}
