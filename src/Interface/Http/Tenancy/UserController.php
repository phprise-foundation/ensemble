<?php

declare(strict_types=1);

namespace App\Interface\Http\Tenancy;

use App\Application\Security\ReadCurrentUser;
use App\Application\Tenancy\AddWorkspaceMember;
use App\Application\Tenancy\DeleteUser;
use App\Application\Tenancy\RegisterUser;
use App\Application\Tenancy\WorkspaceGuard;
use App\Domain\Contract\Tenancy\UserRepository;
use App\Domain\Security\PlainPassword;
use App\Domain\Tenancy\Login;
use App\Domain\Tenancy\MembershipRole;
use App\Domain\Tenancy\WorkspaceId;
use App\Interface\Http\BearerToken;
use App\Interface\Http\JsonResponder;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final readonly class UserController
{
    public function __construct(
        private ReadCurrentUser $currentUser,
        private WorkspaceGuard $guard,
        private RegisterUser $register,
        private AddWorkspaceMember $addMember,
        private DeleteUser $deleteUser,
        private UserRepository $users,
        private UserPresenter $presenter,
        private JsonResponder $responder,
    ) {
    }

    public function list(ServerRequestInterface $request): ResponseInterface
    {
        $this->guard->assertAdmin($this->currentUser->execute(BearerToken::fromRequest($request)));

        return $this->responder->respond(['users' => $this->presenter->presentMany($this->users->all())]);
    }

    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $actor = $this->currentUser->execute(BearerToken::fromRequest($request));
        $this->guard->assertAdmin($actor);
        $body = JsonBody::from($request);
        $login = new Login(JsonBody::string($body, 'login') ?? '');
        $user = $this->register->execute(
            $login,
            new PlainPassword(JsonBody::string($body, 'password') ?? ''),
            JsonBody::string($body, 'displayName') ?? '',
            JsonBody::boolean($body, 'isAdmin') ?? false,
        );
        foreach ($this->workspacesFrom($body) as $workspace) {
            $this->addMember->execute($actor, $workspace['id'], $login, $workspace['role']);
        }

        return $this->responder->respond(['user' => $this->presenter->present($user)], 201);
    }

    public function delete(ServerRequestInterface $request, \App\Domain\Tenancy\UserId $id): ResponseInterface
    {
        $actor = $this->currentUser->execute(BearerToken::fromRequest($request));
        $this->deleteUser->execute($actor, $id);

        return $this->responder->respond(['deleted' => true]);
    }

    /**
     * @param array<array-key, mixed> $body
     * @return list<array{id: WorkspaceId, role: MembershipRole}>
     */
    private function workspacesFrom(array $body): array
    {
        $items = $body['workspaces'] ?? [];
        if (!is_array($items)) {
            throw new \InvalidArgumentException('workspaces must be a list of {id, role}.');
        }
        $workspaces = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                throw new \InvalidArgumentException('workspaces must be a list of {id, role}.');
            }
            $workspaces[] = [
                'id' => new WorkspaceId((string) ($item['id'] ?? '')),
                'role' => MembershipRole::fromString((string) ($item['role'] ?? MembershipRole::Member->value)),
            ];
        }

        return $workspaces;
    }
}
