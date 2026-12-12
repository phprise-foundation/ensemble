<?php

declare(strict_types=1);

namespace App\Application\Tenancy;

use App\Domain\Tenancy\Invitation;
use App\Domain\Tenancy\Workspace;

final readonly class InvitationCreated
{
    public function __construct(
        private Invitation $invitation,
        private string $token,
    ) {
    }

    public function invitation(): Invitation
    {
        return $this->invitation;
    }

    public function token(): string
    {
        return $this->token;
    }
}
