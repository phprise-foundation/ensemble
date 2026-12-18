<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Domain\Contract\Security\ScopedCredentialRepository;
use App\Domain\Security\Credential;
use App\Domain\Security\CredentialAddress;
use App\Domain\Tenancy\User;

final readonly class ListCredentials
{
    public function __construct(
        private ScopedCredentialRepository $credentials,
        private CredentialScopeGuard $guard,
    ) {
    }

    /** @return list<Credential> */
    public function execute(User $actor, CredentialAddress $address): array
    {
        $this->guard->authorize($actor, $address);

        return $this->credentials->all($address);
    }
}
