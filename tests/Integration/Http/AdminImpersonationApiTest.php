<?php

declare(strict_types=1);

namespace App\Tests\Integration\Http;

use App\Tests\Support\TenancyTestApp;
use PHPUnit\Framework\TestCase;
use Throwable;

final class AdminImpersonationApiTest extends TestCase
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

    public function testAdminLogsInAsAnotherUserWithTheAdminPassword(): void
    {
        $this->createUser('bob', 'bob12345', 'Bob');
        $adminId = $this->adminId();

        $data = $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/auth/login',
            ['login' => 'bob/admin', 'password' => 'admin1234'],
        )));

        self::assertSame('bob', $data['user']['login']);
        self::assertFalse($data['user']['isAdmin']);
        self::assertSame($adminId, $this->app->impersonatedBy($data['token']));

        $me = $this->app->json($this->app->handle(
            $this->app->request('GET', '/api/me', [], $data['token']),
        ));
        self::assertSame('bob', $me['user']['login']);
        self::assertFalse($me['user']['isAdmin']);
        self::assertSame([], $me['workspaces']);
    }

    public function testAdminPasswordIsRequiredNotTheTargetPassword(): void
    {
        $this->createUser('bob', 'bob12345', 'Bob');

        $wrongAdmin = $this->app->handle($this->app->request(
            'POST',
            '/api/auth/login',
            ['login' => 'bob/admin', 'password' => 'bob12345'],
        ));
        self::assertSame(401, $wrongAdmin->getStatusCode());

        $wrongPassword = $this->app->handle($this->app->request(
            'POST',
            '/api/auth/login',
            ['login' => 'bob/admin', 'password' => 'wrong12345'],
        ));
        self::assertSame(401, $wrongPassword->getStatusCode());
    }

    public function testNonAdminCannotImpersonate(): void
    {
        $this->createUser('bob', 'bob12345', 'Bob');
        $this->createUser('carol', 'carol12345', 'Carol');

        $response = $this->app->handle($this->app->request(
            'POST',
            '/api/auth/login',
            ['login' => 'bob/carol', 'password' => 'carol12345'],
        ));

        self::assertSame(401, $response->getStatusCode());
    }

    public function testUnknownTargetOrMalformedLoginIsRejected(): void
    {
        $unknown = $this->app->handle($this->app->request(
            'POST',
            '/api/auth/login',
            ['login' => 'ghost/admin', 'password' => 'admin1234'],
        ));
        self::assertSame(401, $unknown->getStatusCode());

        $malformed = $this->app->handle($this->app->request(
            'POST',
            '/api/auth/login',
            ['login' => 'bob/admin/extra', 'password' => 'admin1234'],
        ));
        self::assertSame(422, $malformed->getStatusCode());
        self::assertSame('login', $this->app->json($malformed, 422)['field']);
    }

    public function testNormalLoginStillWorks(): void
    {
        $this->createUser('bob', 'bob12345', 'Bob');

        $data = $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/auth/login',
            ['login' => 'bob', 'password' => 'bob12345'],
        )));

        self::assertSame('bob', $data['user']['login']);
        self::assertNull($this->app->impersonatedBy($data['token']));
    }

    private function adminId(): string
    {
        $data = $this->app->json($this->app->handle(
            $this->app->request('GET', '/api/me', [], $this->adminToken),
        ));

        return $data['user']['id'];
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
}
