<?php

declare(strict_types=1);

namespace App\Domain\Contract\Tenancy;

use App\Domain\Tenancy\Invitation;
use App\Domain\Tenancy\InvitationTokenHash;

interface InvitationRepository
{
    public function add(Invitation $invitation): void;

    public function update(Invitation $invitation): void;

    public function findByTokenHash(InvitationTokenHash $tokenHash): ?Invitation;

    public function findForUpdate(InvitationTokenHash $tokenHash): ?Invitation;
}
