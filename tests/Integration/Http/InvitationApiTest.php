<?php

declare(strict_types=1);

namespace App\Tests\Integration\Http;

use App\Tests\Support\TenancyTestApp;
use PHPUnit\Framework\TestCase;
use Throwable;

final class InvitationApiTest extends TestCase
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

    public function testAdminCreatesAndGuestAcceptsInvitation(): void
    {
        $invite = $this->createInvite(1_234_000);
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $invite['token']);
        self::assertStringContainsString('/#/invite/' . $invite['token'], $invite['url']);
        self::assertSame(1_234_000, $invite['creditMicros']);

        $preview = $this->app->json($this->app->handle(
            $this->app->request('GET', '/api/invites/' . $invite['token']),
        ));
        self::assertSame(1_234_000, $preview['invite']['creditMicros']);
        self::assertSame($invite['expiresAt'], $preview['invite']['expiresAt']);

        $accepted = $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/invites/' . $invite['token'] . '/accept',
            [
                'login' => 'client',
                'password' => 'Client12345!',
                'displayName' => 'Client',
                'workspaceName' => 'Client Workspace',
                'prefix' => 'cli',
            ],
        )), 201);

        self::assertSame('client', $accepted['user']['login']);
        self::assertSame('owner', $accepted['workspace']['role']);
        self::assertSame('CLI', $accepted['workspace']['prefix']);
        self::assertSame('trial', $accepted['workspace']['plan']);
        self::assertSame(0, $accepted['workspace']['creditMicros']);
        self::assertNotSame('', $accepted['token']);

        $me = $this->app->json($this->app->handle(
            $this->app->request('GET', '/api/me', [], $accepted['token']),
        ));
        self::assertSame('client', $me['user']['login']);
        self::assertSame([$accepted['workspace']['id']], array_column($me['workspaces'], 'id'));

        $usage = $this->app->json($this->app->handle(
            $this->app->request('GET', '/api/workspaces/' . $accepted['workspace']['id'] . '/usage', [], $accepted['token']),
        ));
        self::assertSame(1_234_000, $usage['bonusMicros']);
        self::assertSame(1_234_000, $usage['bonusRemainingMicros']);
        self::assertNotNull($usage['bonusExpiresAt']);

        $reused = $this->app->handle($this->app->request(
            'POST',
            '/api/invites/' . $invite['token'] . '/accept',
            [
                'login' => 'second',
                'password' => 'Second12345!',
                'displayName' => 'Second',
                'workspaceName' => 'Second Workspace',
            ],
        ));
        self::assertSame(410, $reused->getStatusCode());
        self::assertTrue($this->app->json($reused, 410)['unavailable']);
    }

    public function testExpiredInvitationIsRejected(): void
    {
        $invite = $this->createInvite();
        $this->app->expireInvitation($invite['token']);

        $preview = $this->app->handle($this->app->request('GET', '/api/invites/' . $invite['token']));
        self::assertSame(410, $preview->getStatusCode());

        $accepted = $this->app->handle($this->app->request(
            'POST',
            '/api/invites/' . $invite['token'] . '/accept',
            [
                'login' => 'late',
                'password' => 'Late123456!',
                'displayName' => 'Late',
                'workspaceName' => 'Late Workspace',
            ],
        ));
        self::assertSame(410, $accepted->getStatusCode());
    }

    public function testOnlyAdminsCreateInvitations(): void
    {
        $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/users',
            ['login' => 'member', 'password' => 'member12345', 'displayName' => 'Member'],
            $this->adminToken,
        )), 201);
        $member = $this->app->login('member', 'member12345');

        $response = $this->app->handle($this->app->request(
            'POST',
            '/api/invites',
            ['creditMicros' => 1_000_000],
            $member,
        ));

        self::assertSame(403, $response->getStatusCode());
    }

    public function testUnknownInvitationIsNotFound(): void
    {
        $token = str_repeat('a', 64);

        self::assertSame(404, $this->app->handle(
            $this->app->request('GET', '/api/invites/' . $token),
        )->getStatusCode());
        self::assertSame(404, $this->app->handle($this->app->request(
            'POST',
            '/api/invites/' . $token . '/accept',
            [
                'login' => 'nobody',
                'password' => 'Nobody12345!',
                'workspaceName' => 'Nowhere',
            ],
        ))->getStatusCode());
    }

    public function testFailedAcceptLeavesInvitationUsable(): void
    {
        $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/users',
            ['login' => 'taken', 'password' => 'taken12345', 'displayName' => 'Taken'],
            $this->adminToken,
        )), 201);
        $invite = $this->createInvite();

        $conflict = $this->app->handle($this->app->request(
            'POST',
            '/api/invites/' . $invite['token'] . '/accept',
            [
                'login' => 'taken',
                'password' => 'Taken12345!',
                'workspaceName' => 'Conflict Workspace',
            ],
        ));
        self::assertSame(409, $conflict->getStatusCode());

        $preview = $this->app->handle($this->app->request('GET', '/api/invites/' . $invite['token']));
        self::assertSame(200, $preview->getStatusCode());

        $accepted = $this->app->handle($this->app->request(
            'POST',
            '/api/invites/' . $invite['token'] . '/accept',
            [
                'login' => 'available',
                'password' => 'Available12345!',
                'workspaceName' => 'Available Workspace',
            ],
        ));
        self::assertSame(201, $accepted->getStatusCode());
    }

    public function testRejectsWeakPasswordAndKeepsInvitationUsable(): void
    {
        $invite = $this->createInvite();

        $weak = $this->app->handle($this->app->request(
            'POST',
            '/api/invites/' . $invite['token'] . '/accept',
            [
                'login' => 'weak',
                'password' => 'client12345',
                'workspaceName' => 'Weak Workspace',
            ],
        ));
        self::assertSame(422, $weak->getStatusCode());
        self::assertSame('password', $this->app->json($weak, 422)['field']);

        self::assertSame(200, $this->app->handle(
            $this->app->request('GET', '/api/invites/' . $invite['token']),
        )->getStatusCode());

        $accepted = $this->app->handle($this->app->request(
            'POST',
            '/api/invites/' . $invite['token'] . '/accept',
            [
                'login' => 'strong',
                'password' => 'Strong12345!',
                'workspaceName' => 'Strong Workspace',
            ],
        ));
        self::assertSame(201, $accepted->getStatusCode());
    }

    public function testRejectsInvalidInvitationParameters(): void
    {
        $negativeCredit = $this->app->handle($this->app->request(
            'POST',
            '/api/invites',
            ['creditMicros' => -1],
            $this->adminToken,
        ));
        self::assertSame(422, $negativeCredit->getStatusCode());
        self::assertSame('creditMicros', $this->app->json($negativeCredit, 422)['field']);

        $shortExpiry = $this->app->handle($this->app->request(
            'POST',
            '/api/invites',
            ['expiresInHours' => 0],
            $this->adminToken,
        ));
        self::assertSame(422, $shortExpiry->getStatusCode());
        self::assertSame('expiresInHours', $this->app->json($shortExpiry, 422)['field']);

        $wrongType = $this->app->handle($this->app->request(
            'POST',
            '/api/invites',
            ['creditMicros' => '5.00'],
            $this->adminToken,
        ));
        self::assertSame(422, $wrongType->getStatusCode());
        self::assertSame('creditMicros', $this->app->json($wrongType, 422)['field']);
    }

    /**
     * @return array<string, mixed>
     */
    private function createInvite(int $creditMicros = 5_000_000): array
    {
        $data = $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/invites',
            ['creditMicros' => $creditMicros],
            $this->adminToken,
        )), 201);

        /** @var array<string, mixed> $invite */
        $invite = $data['invite'];

        return $invite;
    }
}
