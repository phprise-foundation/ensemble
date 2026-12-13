<?php

declare(strict_types=1);

namespace App\Tests\Integration\Http;

use App\Tests\Support\TenancyTestApp;
use PHPUnit\Framework\TestCase;
use Throwable;

final class TrialCreditApiTest extends TestCase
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
        $this->createUser('client', 'client12345', 'Client');
        $this->workspaceId = $this->createWorkspace('Trial', 'TRL', 'client');
    }

    public function testAdminAddsAndRemovesTrialCreditWithoutChangingExpiry(): void
    {
        $before = $this->usage();
        self::assertSame(5_000_000, $before['bonusMicros']);
        self::assertSame(5_000_000, $before['bonusRemainingMicros']);

        $added = $this->app->json($this->app->handle($this->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/credits/trial',
            ['amountMicros' => 2_000_000, 'reason' => 'Extra trial'],
        )));
        self::assertSame(7_000_000, $added['trial']['bonusMicros']);
        self::assertSame(7_000_000, $added['trial']['remainingMicros']);
        self::assertSame('trial_add', $added['adjustment']['kind']);
        self::assertSame('Extra trial', $added['adjustment']['reason']);
        self::assertSame($before['bonusExpiresAt'], $added['trial']['expiresAt']);

        $afterAdd = $this->usage();
        self::assertSame(7_000_000, $afterAdd['bonusMicros']);
        self::assertSame($before['bonusExpiresAt'], $afterAdd['bonusExpiresAt']);

        $removed = $this->app->json($this->app->handle($this->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/credits/trial/remove',
            ['amountMicros' => 3_000_000],
        )));
        self::assertSame(4_000_000, $removed['trial']['bonusMicros']);
        self::assertSame(4_000_000, $removed['trial']['remainingMicros']);
        self::assertSame('trial_remove', $removed['adjustment']['kind']);

        $adjustments = $this->app->creditAdjustments($this->workspaceId);
        $byKind = array_column($adjustments, null, 'kind');
        self::assertSame(5_000_000, (int) $byKind['trial_grant']['amount_micros']);
        self::assertSame(2_000_000, (int) $byKind['trial_add']['amount_micros']);
        self::assertSame(3_000_000, (int) $byKind['trial_remove']['amount_micros']);
    }

    public function testRemovalCannotExceedTheRemainingCredit(): void
    {
        $response = $this->app->handle($this->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/credits/trial/remove',
            ['amountMicros' => 5_000_001],
        ));

        $this->app->json($response, 409);
        self::assertSame(5_000_000, $this->usage()['bonusRemainingMicros']);
        self::assertCount(1, $this->app->creditAdjustments($this->workspaceId));
    }

    public function testPaidWorkspaceIsRejected(): void
    {
        $this->createUser('paidclient', 'paidclient12345', 'Paid Client');
        $this->app->markPaid('paidclient');
        $paidWorkspace = $this->createWorkspace('Paid', 'PAI', 'paidclient');

        $response = $this->app->handle($this->request(
            'POST',
            '/api/workspaces/' . $paidWorkspace . '/credits/trial',
            ['amountMicros' => 1_000_000],
        ));

        $this->app->json($response, 409);
    }

    public function testOnlyAdminsAdjustTrialCredit(): void
    {
        $this->createUser('member', 'member12345', 'Member');
        $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/members',
            ['login' => 'member', 'role' => 'member'],
            $this->adminToken,
        )), 200);
        $member = $this->app->login('member', 'member12345');

        $response = $this->app->handle($this->app->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/credits/trial',
            ['amountMicros' => 1_000_000],
            $member,
        ));

        self::assertSame(403, $response->getStatusCode());
    }

    public function testExpiredTrialIsRejected(): void
    {
        $this->app->expireTrialBonus($this->workspaceId);

        self::assertSame(409, $this->app->handle($this->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/credits/trial',
            ['amountMicros' => 1_000_000],
        ))->getStatusCode());
        self::assertSame(409, $this->app->handle($this->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/credits/trial/remove',
            ['amountMicros' => 1_000_000],
        ))->getStatusCode());
    }

    public function testRejectsInvalidAmountAndUnknownWorkspace(): void
    {
        foreach ([0, -1] as $amount) {
            $response = $this->app->handle($this->request(
                'POST',
                '/api/workspaces/' . $this->workspaceId . '/credits/trial',
                ['amountMicros' => $amount],
            ));
            self::assertSame(422, $response->getStatusCode());
            self::assertSame('amountMicros', $this->app->json($response, 422)['field']);
        }

        $missing = $this->app->handle($this->request(
            'POST',
            '/api/workspaces/' . $this->workspaceId . '/credits/trial',
            [],
        ));
        self::assertSame(422, $missing->getStatusCode());

        $unknown = $this->app->handle($this->request(
            'POST',
            '/api/workspaces/' . str_repeat('a', 32) . '/credits/trial',
            ['amountMicros' => 1_000_000],
        ));
        self::assertSame(404, $unknown->getStatusCode());
    }

    /** @return array<string, mixed> */
    private function usage(): array
    {
        return $this->app->json($this->app->handle($this->app->request(
            'GET',
            '/api/workspaces/' . $this->workspaceId . '/usage',
            [],
            $this->adminToken,
        )));
    }

    /** @param array<array-key, mixed> $body */
    private function request(string $method, string $path, array $body): \Psr\Http\Message\ServerRequestInterface
    {
        return $this->app->request($method, $path, $body, $this->adminToken);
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

    private function createWorkspace(string $name, string $prefix, string $owner): string
    {
        $data = $this->app->json($this->app->handle($this->app->request(
            'POST',
            '/api/workspaces',
            ['name' => $name, 'prefix' => $prefix, 'owner' => $owner],
            $this->adminToken,
        )), 201);

        return $data['workspace']['id'];
    }
}
