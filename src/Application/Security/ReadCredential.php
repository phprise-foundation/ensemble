<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Domain\Contract\Security\ScopedCredentialRepository;
use App\Domain\Exception\NotFoundException;
use App\Domain\Security\Credential;
use App\Domain\Security\CredentialReference;
use App\Domain\Tenancy\User;

final readonly class ReadCredential
{
    public function __construct(
        private ScopedCredentialRepository $credentials,
        private CredentialScopeGuard $guard,
    ) {
    }

    public function execute(User $actor, CredentialReference $reference): Credential
    {
        $this->guard->authorize($actor, $reference->address());

        return $this->credentials->find($reference->id(), $reference->address())
            ?? throw NotFoundException::secret();
    }
}
