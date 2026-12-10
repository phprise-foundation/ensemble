<?php

declare(strict_types=1);

namespace App\Application\Tenancy;

use App\Domain\Contract\Tenancy\InvitationRepository;
use App\Domain\Contract\Tenancy\UnitOfWork;
use App\Domain\Exception\NotFoundException;
use App\Domain\Security\StrongPassword;
use App\Domain\Tenancy\InvitationTokenHash;
use App\Domain\Tenancy\Login;
use App\Domain\Tenancy\WorkspacePrefix;
use DateTimeImmutable;

final readonly class AcceptInvitation
{
    public function __construct(
        private InvitationRepository $invitations,
        private RegisterUser $registerUser,
        private ProvisionWorkspace $provision,
        private UnitOfWork $unitOfWork,
    ) {
    }

    public function execute(
        string $token,
        string $workspaceName,
        ?WorkspacePrefix $prefix,
        Login $login,
        StrongPassword $password,
        string $displayName,
    ): AcceptedInvitation {
        /** @var AcceptedInvitation $accepted */
        $accepted = $this->unitOfWork->run(function () use (
            $token,
            $workspaceName,
            $prefix,
            $login,
            $password,
            $displayName,
        ): AcceptedInvitation {
            $invitation = $this->invitations->findForUpdate(
                InvitationTokenHash::fromToken($token),
            ) ?? throw NotFoundException::invitation();
            $now = new DateTimeImmutable();
            $invitation->assertUsable($now);
            $user = $this->registerUser->execute($login, $password->plain(), $displayName, false);
            $workspace = $this->provision->execute(
                $user,
                $workspaceName,
                $prefix ?? WorkspacePrefix::fromName($workspaceName),
                $invitation->creditMicros(),
            );
            $invitation->consume($user->id(), $workspace->id(), $now);
            $this->invitations->update($invitation);

            return new AcceptedInvitation($user, $workspace);
        });

        return $accepted;
    }
}
