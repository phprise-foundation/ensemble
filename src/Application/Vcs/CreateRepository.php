<?php

declare(strict_types=1);

namespace App\Application\Vcs;

use App\Application\Security\CredentialInput;
use App\Application\Tenancy\WorkspaceGuard;
use App\Domain\Contract\Security\CredentialAuditRepository;
use App\Domain\Contract\Security\ScopedCredentialCounter;
use App\Domain\Contract\Security\ScopedCredentialRepository;
use App\Domain\Contract\Security\SecretCipher;
use App\Domain\Contract\Tenancy\UnitOfWork;
use App\Domain\Contract\Tenancy\WorkspaceRepository;
use App\Domain\Contract\Vcs\GitRepositories;
use App\Domain\Exception\ConflictException;
use App\Domain\Exception\LimitReachedException;
use App\Domain\Exception\NotFoundException;
use App\Domain\Security\Ciphertext;
use App\Domain\Security\Credential;
use App\Domain\Security\CredentialAction;
use App\Domain\Security\CredentialAddress;
use App\Domain\Security\CredentialAudit;
use App\Domain\Security\CredentialAuditId;
use App\Domain\Security\CredentialId;
use App\Domain\Tenancy\PlanLimits;
use App\Domain\Tenancy\User;
use App\Domain\Tenancy\Workspace;
use App\Domain\Tenancy\WorkspaceId;
use App\Domain\Vcs\GitRepository;
use App\Domain\Vcs\GitRepositoryId;
use App\Domain\Vcs\PrivacyMode;
use App\Domain\Vcs\Provider;
use DateTimeImmutable;

final readonly class CreateRepository
{
    public function __construct(
        private GitRepositories $repositories,
        private ScopedCredentialRepository $secrets,
        private CredentialAuditRepository $audits,
        private SecretCipher $cipher,
        private WorkspaceRepository $workspaces,
        private WorkspaceGuard $guard,
        private UnitOfWork $unitOfWork,
    ) {
    }

    /** @param list<CredentialInput> $credentials */
    public function execute(
        User $actor,
        WorkspaceId $workspaceId,
        string $name,
        Provider $provider,
        string $url,
        string $baseBranch,
        ?CredentialId $secretId,
        array $credentials = [],
        PrivacyMode $privacyMode = PrivacyMode::Default,
    ): GitRepository {
        $this->guard->assertManager($actor, $workspaceId);
        $workspace = $this->workspaces->find($workspaceId) ?? throw NotFoundException::workspace();
        $repository = $this->newRepository($workspaceId, $name, $provider, $url, $baseBranch, $secretId, $privacyMode);
        $this->assertSourceAvailable($workspace, $repository);
        $this->assertSecretReference($repository, $secretId);
        $prepared = $this->prepareCredentials($repository, $credentials);
        $this->unitOfWork->run(fn(): null => $this->persist($actor, $repository, $prepared));

        return $repository;
    }

    private function newRepository(
        WorkspaceId $workspaceId,
        string $name,
        Provider $provider,
        string $url,
        string $baseBranch,
        ?CredentialId $secretId,
        PrivacyMode $privacyMode,
    ): GitRepository {
        return new GitRepository(
            GitRepositoryId::generate(),
            $workspaceId,
            $name,
            $provider,
            $url,
            $baseBranch,
            $secretId,
            privacyMode: $privacyMode,
        );
    }

    private function assertSourceAvailable(Workspace $workspace, GitRepository $repository): void
    {
        $limit = $workspace->plan()->sourcesPerWorkspace();
        if (count($this->repositories->all($workspace->id())) >= $limit) {
            throw LimitReachedException::for('sources per workspace', $limit);
        }
        if ($this->repositories->findByName($workspace->id(), $repository->name()) !== null) {
            throw ConflictException::duplicateName('repository');
        }
    }

    private function assertSecretReference(GitRepository $repository, ?CredentialId $secretId): void
    {
        if ($secretId === null) {
            return;
        }
        $address = CredentialAddress::workspace($repository->workspaceId());
        $this->secrets->find($secretId, $address) ?? throw NotFoundException::secret();
    }

    /**
     * @param list<CredentialInput> $inputs
     * @return list<Credential>
     */
    private function prepareCredentials(GitRepository $repository, array $inputs): array
    {
        if ($inputs === []) {
            return [];
        }
        $address = CredentialAddress::source($repository->workspaceId(), $repository->id());
        $this->assertQuota($repository->workspaceId(), count($inputs));
        $this->assertUniqueNames($inputs, $address);

        return array_map(fn(CredentialInput $input): Credential => $this->credential($repository, $input), $inputs);
    }

    private function assertQuota(WorkspaceId $workspaceId, int $incoming): void
    {
        $existing = $this->secrets instanceof ScopedCredentialCounter
            ? $this->secrets->countInWorkspace($workspaceId)
            : 0;
        if ($existing + $incoming > PlanLimits::SECRETS_PER_WORKSPACE) {
            throw LimitReachedException::for('secrets per workspace', PlanLimits::SECRETS_PER_WORKSPACE);
        }
    }

    /** @param list<CredentialInput> $inputs */
    private function assertUniqueNames(array $inputs, CredentialAddress $address): void
    {
        $seen = [];
        foreach ($inputs as $input) {
            $name = $input->name();
            if (isset($seen[$name->value()]) || $this->secrets->findByName($name, $address) !== null) {
                throw ConflictException::duplicateName('secret');
            }
            $seen[$name->value()] = true;
        }
    }

    private function credential(GitRepository $repository, CredentialInput $input): Credential
    {
        $address = CredentialAddress::source($repository->workspaceId(), $repository->id());
        $now = new DateTimeImmutable();
        $ciphertext = new Ciphertext($this->cipher->encrypt($input->value()->value()));

        return new Credential(
            CredentialId::generate(),
            $repository->workspaceId(),
            $address->scope(),
            $input->name(),
            $ciphertext,
            $now,
            $now,
        );
    }

    /** @param list<Credential> $credentials */
    private function persist(User $actor, GitRepository $repository, array $credentials): null
    {
        $this->repositories->add($repository);
        foreach ($credentials as $credential) {
            $this->secrets->add($credential);
            $this->audits->append($this->audit($actor, $credential));
        }

        return null;
    }

    private function audit(User $actor, Credential $credential): CredentialAudit
    {
        return new CredentialAudit(
            CredentialAuditId::generate(),
            $credential->workspaceId(),
            $actor->id(),
            $actor->login(),
            CredentialAction::Create,
            $credential->scope(),
            $credential->name(),
            $credential->createdAt(),
        );
    }
}
