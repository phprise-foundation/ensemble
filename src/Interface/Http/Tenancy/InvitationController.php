<?php

declare(strict_types=1);

namespace App\Interface\Http\Tenancy;

use App\Application\Security\AuthenticateUser;
use App\Application\Security\ReadCurrentUser;
use App\Application\Tenancy\AcceptInvitation;
use App\Application\Tenancy\CreateInvitation;
use App\Application\Tenancy\ReadInvitation;
use App\Domain\Exception\ValidationException;
use App\Domain\Security\StrongPassword;
use App\Domain\Tenancy\Login;
use App\Domain\Tenancy\MembershipRole;
use App\Domain\Tenancy\PlanLimits;
use App\Domain\Tenancy\WorkspacePrefix;
use App\Interface\Http\BearerToken;
use App\Interface\Http\JsonResponder;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final readonly class InvitationController
{
    public function __construct(
        private ReadCurrentUser $currentUser,
        private CreateInvitation $createInvitation,
        private ReadInvitation $readInvitation,
        private AcceptInvitation $acceptInvitation,
        private AuthenticateUser $authenticate,
        private AppUrl $appUrl,
        private InvitationPresenter $invitations,
        private UserPresenter $users,
        private WorkspacePresenter $workspaces,
        private JsonResponder $responder,
    ) {
    }

    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $actor = $this->currentUser->execute(BearerToken::fromRequest($request));
        $body = JsonBody::from($request);
        $created = $this->createInvitation->execute(
            $actor,
            $this->integerOr($body, 'creditMicros', PlanLimits::TRIAL_BONUS_MICROS),
            $this->integerOr($body, 'expiresInHours', PlanLimits::INVITATION_HOURS),
        );
        $url = $this->appUrl->inviteUrl($request, $created->token());

        return $this->responder->respond([
            'invite' => $this->invitations->present($created->invitation(), $created->token(), $url),
        ], 201);
    }

    public function preview(string $token): ResponseInterface
    {
        return $this->responder->respond([
            'invite' => $this->invitations->present($this->readInvitation->execute($token)),
        ]);
    }

    public function accept(ServerRequestInterface $request, string $token): ResponseInterface
    {
        $body = JsonBody::from($request);
        $login = new Login(JsonBody::string($body, 'login') ?? '');
        $password = new StrongPassword(JsonBody::string($body, 'password') ?? '');
        $accepted = $this->acceptInvitation->execute(
            $token,
            JsonBody::string($body, 'workspaceName') ?? '',
            $this->prefix(JsonBody::string($body, 'prefix')),
            $login,
            $password,
            JsonBody::string($body, 'displayName') ?? '',
        );
        $session = $this->authenticate->execute($login, $password->plain());

        return $this->responder->respond([
            'token' => $session->token(),
            'user' => $this->users->present($session->user()),
            'workspace' => $this->workspaces->present($accepted->workspace(), MembershipRole::Owner),
        ], 201);
    }

    /**
     * @param array<array-key, mixed> $body
     */
    private function integerOr(array $body, string $key, int $default): int
    {
        if (!array_key_exists($key, $body)) {
            return $default;
        }
        $value = JsonBody::integer($body, $key);
        if ($value === null) {
            throw new ValidationException($key, $key . ' must be an integer.');
        }

        return $value;
    }

    private function prefix(?string $prefix): ?WorkspacePrefix
    {
        if ($prefix === null || $prefix === '') {
            return null;
        }

        return new WorkspacePrefix($prefix);
    }
}
