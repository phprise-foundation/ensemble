<?php

declare(strict_types=1);

namespace App\Application\Tenancy;

use App\Domain\Contract\Tenancy\InvitationRepository;
use App\Domain\Exception\NotFoundException;
use App\Domain\Tenancy\Invitation;
use App\Domain\Tenancy\InvitationTokenHash;
use DateTimeImmutable;

final readonly class ReadInvitation
{
    public function __construct(private InvitationRepository $invitations)
    {
    }

    public function execute(string $token): Invitation
    {
        $invitation = $this->invitations->findByTokenHash(
            InvitationTokenHash::fromToken($token),
        ) ?? throw NotFoundException::invitation();
        $invitation->assertUsable(new DateTimeImmutable());

        return $invitation;
    }
}
