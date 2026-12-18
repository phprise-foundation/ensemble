<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Application\Tenancy\Install;
use App\Domain\Security\PlainPassword;
use App\Domain\Tenancy\Login;
use App\Domain\Tenancy\WorkspacePrefix;
use App\Infrastructure\Authentication\ArgonPasswordHasher;
use App\Infrastructure\Bootstrap\TenancyBootstrap;
use App\Infrastructure\Persistence\Doctrine\DoctrineEntityManagerFactory;
use App\Infrastructure\Persistence\Doctrine\Mapper\MembershipRecordMapper;
use App\Infrastructure\Persistence\Doctrine\Mapper\UserRecordMapper;
use App\Infrastructure\Persistence\Doctrine\Mapper\WorkspaceRecordMapper;
use App\Infrastructure\Persistence\Doctrine\Repository\DoctrineMembershipRepository;
use App\Infrastructure\Persistence\Doctrine\Repository\DoctrineUserRepository;
use App\Infrastructure\Persistence\Doctrine\Repository\DoctrineWorkspaceRepository;
use App\Interface\Http\JsonResponder;
use App\Interface\Http\Tenancy\TenancyRouter;
use GuzzleHttp\Psr7\ServerRequest;
use PHPUnit\Framework\Assert;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;

final class TenancyTestApp
{
    private TenancyRouter $router;

    private \App\Infrastructure\Bootstrap\TenancyBootstrap $bootstrap;

    private \Doctrine\ORM\EntityManagerInterface $entityManager;

    private DoctrineEntityManagerFactory $factory;

    public function __construct(
        string $adminLogin = 'admin',
        string $adminPassword = 'admin1234',
        string $workspaceName = 'Default',
        string $workspacePrefix = 'KAN',
    ) {
        $factory = DoctrineEntityManagerFactory::fromEnvironment(true);
        $this->factory = $factory;
        $entityManager = $factory->recreateSchema();
        $this->entityManager = $entityManager;
        $users = new DoctrineUserRepository($entityManager, new UserRecordMapper());
        $workspaces = new DoctrineWorkspaceRepository($entityManager, new WorkspaceRecordMapper());
        $memberships = new DoctrineMembershipRepository($entityManager, new MembershipRecordMapper());
        $install = new Install($users, $workspaces, $memberships, new ArgonPasswordHasher());
        $install->execute(
            new Login($adminLogin),
            new PlainPassword($adminPassword),
            $workspaceName,
            new WorkspacePrefix($workspacePrefix),
        );
        $this->bootstrap = new TenancyBootstrap($factory, new JsonResponder());
        $this->router = $this->bootstrap->router();
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->bootstrap->isEntityManagerOpen()) {
            $this->bootstrap = new TenancyBootstrap($this->factory, new JsonResponder());
            $this->router = $this->bootstrap->router();
        }

        return $this->router->handle($request);
    }

    public function markPaid(string $login): void
    {
        $this->entityManager->getConnection()->executeStatement(
            'UPDATE users SET paid_at = now() WHERE login = :login',
            ['login' => $login],
        );
        $this->entityManager->clear();
        $this->bootstrap->clearEntityManager();
    }

    public function expireInvitation(string $token): void
    {
        $this->entityManager->getConnection()->executeStatement(
            'UPDATE invitations SET expires_at = :past WHERE token_hash = :hash',
            ['past' => (new \DateTimeImmutable('-1 minute'))->format('Y-m-d H:i:s'), 'hash' => hash('sha256', $token)],
        );
        $this->entityManager->clear();
        $this->bootstrap->clearEntityManager();
    }

    public function expireSession(string $token): void
    {
        $this->entityManager->getConnection()->executeStatement(
            'UPDATE sessions SET expires_at = :past WHERE token_hash = :hash',
            ['past' => (new \DateTimeImmutable('-1 minute'))->format('Y-m-d H:i:s'), 'hash' => hash('sha256', $token)],
        );
        $this->entityManager->clear();
        $this->bootstrap->clearEntityManager();
    }

    public function tieWorkspaceChatTimestamps(string $workspaceId): void
    {
        $this->entityManager->getConnection()->executeStatement(
            'UPDATE workspace_chat_messages SET created_at = :same WHERE workspace_id = :workspace',
            ['same' => '2026-01-01 00:00:00+00', 'workspace' => $workspaceId],
        );
        $this->entityManager->clear();
        $this->bootstrap->clearEntityManager();
    }

    public function impersonatedBy(string $token): ?string
    {
        $value = $this->entityManager->getConnection()->fetchOne(
            'SELECT impersonator_id FROM sessions WHERE token_hash = :hash',
            ['hash' => hash('sha256', $token)],
        );

        return is_string($value) ? $value : null;
    }

    public function expireTrialBonus(string $workspaceId): void
    {
        $this->entityManager->getConnection()->executeStatement(
            'UPDATE workspaces SET bonus_expires_at = :past WHERE id = :id',
            ['past' => (new \DateTimeImmutable('-1 minute'))->format('Y-m-d H:i:s'), 'id' => $workspaceId],
        );
        $this->entityManager->clear();
        $this->bootstrap->clearEntityManager();
    }

    /** @param array<string, mixed> $params */
    public function executeStatement(string $sql, array $params = []): void
    {
        $this->entityManager->getConnection()->executeStatement($sql, $params);
        $this->entityManager->clear();
        $this->bootstrap->clearEntityManager();
    }

    /** @return list<array<string, mixed>> */
    public function creditAdjustments(string $workspaceId): array
    {
        return $this->entityManager->getConnection()->fetchAllAssociative(
            'SELECT kind, amount_micros, reason, bonus_micros_after, bonus_consumed_micros_after
             FROM credit_adjustments
             WHERE workspace_id = :workspace
             ORDER BY created_at, id',
            ['workspace' => $workspaceId],
        );
    }

    public function login(string $login, string $password): string
    {
        $response = $this->handle($this->request('POST', '/api/auth/login', [
            'login' => $login,
            'password' => $password,
        ]));
        /** @var array<array-key, mixed> $data */
        $data = json_decode((string) $response->getBody(), true);
        Assert::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $token = $data['token'] ?? null;
        if (!is_string($token)) {
            throw new RuntimeException('Login response has no token.');
        }

        return $token;
    }

    /** @param array<array-key, mixed> $body */
    public function request(string $method, string $path, array $body = [], ?string $token = null): ServerRequestInterface
    {
        $headers = ['Content-Type' => 'application/json'];
        if ($token !== null) {
            $headers['Authorization'] = 'Bearer ' . $token;
        }

        $request = new ServerRequest($method, $path, $headers, (string) json_encode($body));
        parse_str($request->getUri()->getQuery(), $query);

        return $request->withQueryParams($query);
    }

    /** @return array<array-key, mixed> */
    public function json(ResponseInterface $response, int $expected = 200): array
    {
        Assert::assertSame($expected, $response->getStatusCode(), (string) $response->getBody());
        /** @var mixed $data */
        $data = json_decode((string) $response->getBody(), true);
        if (!is_array($data)) {
            throw new RuntimeException('Response is not a JSON object.');
        }

        return $data;
    }
}
