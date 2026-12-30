<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Domain\Contract\Security\CredentialAuditRepository;
use App\Domain\Contract\Security\ScopedCredentialRepository;
use App\Domain\Contract\Tenancy\UnitOfWork;
use App\Domain\Contract\Vcs\GitRepositories;
use App\Domain\Exception\ConflictException;
use App\Domain\Exception\NotFoundException;
use App\Domain\Security\Credential;
use App\Domain\Security\CredentialAction;
use App\Domain\Security\CredentialAudit;
use App\Domain\Security\CredentialAuditId;
use App\Domain\Security\CredentialReference;
use App\Domain\Tenancy\User;
use DateTimeImmutable;

final readonly class DeleteCredential
{
    public function __construct(
        private ScopedCredentialRepository $credentials,
        private CredentialAuditRepository $audits,
        private GitRepositories $repositories,
        private CredentialScopeGuard $guard,
        private UnitOfWork $unitOfWork,
    ) {
    }

    public function execute(User $actor, CredentialReference $reference): void
    {
        $this->guard->authorize($actor, $reference->address());
        $this->unitOfWork->run(fn(): null => $this->persist($actor, $reference));
    }

    private function persist(User $actor, CredentialReference $reference): null
    {
        $credential = $this->credentials->find($reference->id(), $reference->address())
            ?? throw NotFoundException::secret();
        if ($this->repositories->referenced($credential->id())) {
            throw ConflictException::inUse('secret');
        }
        $now = new DateTimeImmutable();
        $this->credentials->delete($credential);
        $this->audits->append($this->audit($actor, $credential, $now));

        return null;
    }

    private function audit(User $actor, Credential $credential, DateTimeImmutable $at): CredentialAudit
    {
        return new CredentialAudit(
            CredentialAuditId::generate(),
            $credential->workspaceId(),
            $actor->id(),
            $actor->login(),
            CredentialAction::Delete,
            $credential->scope(),
            $credential->name(),
            $at,
        );
    }
}
