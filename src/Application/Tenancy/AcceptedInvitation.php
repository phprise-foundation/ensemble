<?php

declare(strict_types=1);

namespace App\Application\Tenancy;

use App\Domain\Tenancy\User;
use App\Domain\Tenancy\Workspace;

final readonly class AcceptedInvitation
{
    public function __construct(
        private User $user,
        private Workspace $workspace,
    ) {
    }

    public function user(): User
    {
        return $this->user;
    }

    public function workspace(): Workspace
    {
        return $this->workspace;
    }
}
