<?php

declare(strict_types=1);

namespace App\Tests\Integration\Http;

use App\Tests\Support\TenancyTestApp;
use PHPUnit\Framework\TestCase;
use Throwable;

final class UsageApiTest extends TestCase
{
    private TenancyTestApp $app;

    protected function setUp(): void
    {
        try {
            $this->app = new TenancyTestApp();
        } catch (Throwable $error) {
            self::markTestSkipped('PostgreSQL test database unavailable: ' . $error->getMessage());
        }
    }

    public function testNewWorkspacesStartWithATrialBonusAndNoUsage(): void
    {
        $admin = $this->app->login('admin', 'admin1234');
        $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/users',
            ['login' => 'trial', 'password' => 'trial12345', 'displayName' => 'Trial'],
            $admin,
        )), 201);
        $token = $this->app->login('trial', 'trial12345');
        $created = $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces',
            ['name' => 'Metered', 'prefix' => 'MTR'],
            $token,
        )), 201);
        $workspaceId = $created['workspace']['id'];

        $usage = $this->app->json($this->app->handle($this->app->request(
            'GET',
            '/api/workspaces/' . $workspaceId . '/usage',
            [],
            $token,
        )));

        self::assertSame(0, $usage['creditMicros']);
        self::assertSame(5_000_000, $usage['bonusMicros']);
        self::assertSame(5_000_000, $usage['bonusRemainingMicros']);
        self::assertSame(0, $usage['chargedMicros']);
        self::assertSame(5_000_000, $usage['remainingMicros']);
        self::assertSame(0, $usage['paidRemainingMicros']);
        self::assertNotNull($usage['bonusExpiresAt']);
        self::assertSame(0, $usage['today']['chargedMicros']);
        self::assertSame(0, $usage['month']['chargedMicros']);
    }

    public function testUsageReportsStorageAndOwnerCanCleanIt(): void
    {
        $token = $this->app->login('admin', 'admin1234');
        $created = $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces',
            ['name' => 'Storage', 'prefix' => 'STG'],
            $token,
        )), 201);
        $workspaceId = $created['workspace']['id'];

        $usage = $this->app->json($this->app->handle($this->app->request(
            'GET',
            '/api/workspaces/' . $workspaceId . '/usage',
            [],
            $token,
        )));
        self::assertSame(0, $usage['storage']['usedBytes']);
        self::assertSame(2_147_483_648, $usage['storage']['limitBytes']);

        $clean = $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $workspaceId . '/workdirs/clean',
            [],
            $token,
        )), 200);
        self::assertSame(0, $clean['archived']);
        self::assertSame(0, $clean['freedBytes']);

        $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/users',
            ['login' => 'bob', 'password' => 'bob12345', 'displayName' => 'Bob'],
            $token,
        )), 201);
        $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $workspaceId . '/members',
            ['login' => 'bob', 'role' => 'member'],
            $token,
        )), 200);
        $bob = $this->app->login('bob', 'bob12345');
        $forbidden = $this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $workspaceId . '/workdirs/clean',
            [],
            $bob,
        ));
        self::assertSame(403, $forbidden->getStatusCode());
    }
}
