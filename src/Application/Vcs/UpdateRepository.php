<?php

declare(strict_types=1);

namespace App\Application\Vcs;

use App\Application\Tenancy\WorkspaceGuard;
use App\Domain\Contract\Security\ScopedCredentialRepository;
use App\Domain\Contract\Vcs\GitRepositories;
use App\Domain\Exception\ConflictException;
use App\Domain\Exception\NotFoundException;
use App\Domain\Security\CredentialId;
use App\Domain\Tenancy\User;
use App\Domain\Tenancy\WorkspaceId;
use App\Domain\Vcs\GitRepository;
use App\Domain\Vcs\GitRepositoryId;
use App\Domain\Vcs\PrivacyMode;
use DateTimeImmutable;

final readonly class UpdateRepository
{
    public function __construct(
        private GitRepositories $repositories,
        private ScopedCredentialRepository $secrets,
        private WorkspaceGuard $guard,
    ) {
    }

    public function execute(
        User $actor,
        WorkspaceId $workspaceId,
        GitRepositoryId $id,
        ?string $name,
        ?string $url,
        ?string $baseBranch,
        ?CredentialId $secretId,
        bool $changeSecret,
        ?PrivacyMode $privacyMode = null,
    ): GitRepository {
        $this->guard->assertManager($actor, $workspaceId);
        $repository = $this->repositories->find($workspaceId, $id) ?? throw NotFoundException::repository();
        if ($name !== null) {
            $repository->rename($name);
            $this->guardName($workspaceId, $repository);
        }
        if ($url !== null) {
            $repository->changeUrl($url);
        }
        if ($baseBranch !== null) {
            $repository->changeBaseBranch($baseBranch);
        }
        if ($changeSecret) {
            if ($secretId !== null) {
                $this->secrets->findForRepository($repository, $secretId) ?? throw NotFoundException::secret();
            }
            $repository->useSecret($secretId);
        }
        if ($privacyMode !== null) {
            $repository->changePrivacyMode($privacyMode);
        }
        $repository->touch(new DateTimeImmutable());
        $this->repositories->update($repository);

        return $repository;
    }

    private function guardName(WorkspaceId $workspaceId, GitRepository $repository): void
    {
        $existing = $this->repositories->findByName($workspaceId, $repository->name());
        if ($existing === null || $existing->id()->equals($repository->id())) {
            return;
        }

        throw ConflictException::duplicateName('repository');
    }
}
