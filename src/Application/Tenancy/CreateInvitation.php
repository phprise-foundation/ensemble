<?php

declare(strict_types=1);

namespace App\Application\Tenancy;

use App\Domain\Contract\Tenancy\InvitationRepository;
use App\Domain\Contract\Tenancy\TokenGenerator;
use App\Domain\Exception\ValidationException;
use App\Domain\Tenancy\Invitation;
use App\Domain\Tenancy\InvitationId;
use App\Domain\Tenancy\InvitationTokenHash;
use App\Domain\Tenancy\PlanLimits;
use App\Domain\Tenancy\User;
use DateTimeImmutable;

final readonly class CreateInvitation
{
    public function __construct(
        private WorkspaceGuard $guard,
        private InvitationRepository $invitations,
        private TokenGenerator $tokens,
    ) {
    }

    public function execute(User $actor, int $creditMicros, int $expiresInHours): InvitationCreated
    {
        $this->guard->assertAdmin($actor);
        $this->assertExpiry($expiresInHours);
        $token = $this->tokens->generate();
        $invitation = new Invitation(
            InvitationId::generate(),
            InvitationTokenHash::fromToken($token),
            $creditMicros,
            new DateTimeImmutable('+' . $expiresInHours . ' hours'),
        );
        $this->invitations->add($invitation);

        return new InvitationCreated($invitation, $token);
    }

    private function assertExpiry(int $expiresInHours): void
    {
        if ($expiresInHours < 1 || $expiresInHours > PlanLimits::MAX_INVITATION_HOURS) {
            throw new ValidationException(
                'expiresInHours',
                sprintf('Expiration must be between 1 and %d hours.', PlanLimits::MAX_INVITATION_HOURS),
            );
        }
    }
}
