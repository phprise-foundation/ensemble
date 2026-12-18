<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Domain\Contract\Security\CredentialAuditRepository;
use App\Domain\Contract\Security\ScopedCredentialRepository;
use App\Domain\Contract\Security\SecretCipher;
use App\Domain\Contract\Tenancy\UnitOfWork;
use App\Domain\Exception\NotFoundException;
use App\Domain\Security\Ciphertext;
use App\Domain\Security\Credential;
use App\Domain\Security\CredentialAction;
use App\Domain\Security\CredentialAudit;
use App\Domain\Security\CredentialAuditId;
use App\Domain\Tenancy\User;
use DateTimeImmutable;

final readonly class RotateCredential
{
    public function __construct(
        private ScopedCredentialRepository $credentials,
        private CredentialAuditRepository $audits,
        private SecretCipher $cipher,
        private CredentialScopeGuard $guard,
        private UnitOfWork $unitOfWork,
    ) {
    }

    public function execute(User $actor, CredentialChange $change): Credential
    {
        $this->guard->authorize($actor, $change->reference()->address());

        /** @var Credential $credential */
        $credential = $this->unitOfWork->run(
            fn(): Credential => $this->persist($actor, $change),
        );

        return $credential;
    }

    private function persist(User $actor, CredentialChange $change): Credential
    {
        $reference = $change->reference();
        $credential = $this->credentials->find($reference->id(), $reference->address())
            ?? throw NotFoundException::secret();
        $now = new DateTimeImmutable();
        $credential->rotate(new Ciphertext($this->cipher->encrypt($change->value()->value())), $now);
        $this->credentials->update($credential);
        $this->audits->append(new CredentialAudit(
            CredentialAuditId::generate(),
            $credential->workspaceId(),
            $actor->id(),
            $actor->login(),
            CredentialAction::Rotate,
            $credential->scope(),
            $credential->name(),
            $now,
        ));

        return $credential;
    }
}
