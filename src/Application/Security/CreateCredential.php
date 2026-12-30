<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Domain\Contract\Security\CredentialAuditRepository;
use App\Domain\Contract\Security\ScopedCredentialCounter;
use App\Domain\Contract\Security\ScopedCredentialRepository;
use App\Domain\Contract\Security\SecretCipher;
use App\Domain\Contract\Tenancy\UnitOfWork;
use App\Domain\Exception\ConflictException;
use App\Domain\Exception\LimitReachedException;
use App\Domain\Security\Ciphertext;
use App\Domain\Security\Credential;
use App\Domain\Security\CredentialAction;
use App\Domain\Security\CredentialAudit;
use App\Domain\Security\CredentialAuditId;
use App\Domain\Security\CredentialId;
use App\Domain\Tenancy\PlanLimits;
use App\Domain\Tenancy\User;
use DateTimeImmutable;

final readonly class CreateCredential
{
    public function __construct(
        private ScopedCredentialRepository $credentials,
        private CredentialAuditRepository $audits,
        private SecretCipher $cipher,
        private CredentialScopeGuard $guard,
        private UnitOfWork $unitOfWork,
    ) {
    }

    public function execute(User $actor, CredentialDraft $draft): Credential
    {
        $this->guard->authorize($actor, $draft->address());

        /** @var Credential $credential */
        $credential = $this->unitOfWork->run(
            fn(): Credential => $this->persist($actor, $draft),
        );

        return $credential;
    }

    private function persist(User $actor, CredentialDraft $draft): Credential
    {
        $this->assertAvailable($draft);
        $now = new DateTimeImmutable();
        $credential = $this->newCredential($draft, $now);
        $this->credentials->add($credential);
        $this->audits->append($this->audit($actor, $credential, CredentialAction::Create, $now));

        return $credential;
    }

    private function assertAvailable(CredentialDraft $draft): void
    {
        $address = $draft->address();
        $existing = $this->credentials instanceof ScopedCredentialCounter
            ? $this->credentials->countInWorkspace($address->workspaceId())
            : count($this->credentials->all($address));
        if ($existing >= PlanLimits::SECRETS_PER_WORKSPACE) {
            throw LimitReachedException::for('secrets per workspace', PlanLimits::SECRETS_PER_WORKSPACE);
        }
        if ($this->credentials->findByName($draft->name(), $address) !== null) {
            throw ConflictException::duplicateName('secret');
        }
    }

    private function newCredential(CredentialDraft $draft, DateTimeImmutable $now): Credential
    {
        $address = $draft->address();
        $ciphertext = new Ciphertext($this->cipher->encrypt($draft->value()->value()));

        return new Credential(
            CredentialId::generate(),
            $address->workspaceId(),
            $address->scope(),
            $draft->name(),
            $ciphertext,
            $now,
            $now,
        );
    }

    private function audit(
        User $actor,
        Credential $credential,
        CredentialAction $action,
        DateTimeImmutable $at,
    ): CredentialAudit {
        return new CredentialAudit(
            CredentialAuditId::generate(),
            $credential->workspaceId(),
            $actor->id(),
            $actor->login(),
            $action,
            $credential->scope(),
            $credential->name(),
            $at,
        );
    }
}
