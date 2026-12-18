<?php

declare(strict_types=1);

namespace App\Application\Vcs;

use App\Application\Tenancy\WorkspaceGuard;
use App\Domain\Contract\Security\ScopedCredentialRepository;
use App\Domain\Contract\Tenancy\WorkspaceRepository;
use App\Domain\Contract\Vcs\GitRepositories;
use App\Domain\Exception\ConflictException;
use App\Domain\Exception\NotFoundException;
use App\Domain\Security\CredentialId;
use App\Domain\Tenancy\User;
use App\Domain\Tenancy\WorkspaceId;
use App\Domain\Vcs\GitRepository;
use App\Domain\Vcs\GitRepositoryId;
use App\Domain\Vcs\PrivacyMode;
use App\Domain\Vcs\Provider;
use App\Domain\Exception\LimitReachedException;

final readonly class CreateRepository
{
    public function __construct(
        private GitRepositories $repositories,
        private ScopedCredentialRepository $secrets,
        private WorkspaceRepository $workspaces,
        private WorkspaceGuard $guard,
    ) {
    }

    public function execute(
        User $actor,
        WorkspaceId $workspaceId,
        string $name,
        Provider $provider,
        string $url,
        string $baseBranch,
        ?CredentialId $secretId,
        PrivacyMode $privacyMode = PrivacyMode::Default,
    ): GitRepository {
        $this->guard->assertManager($actor, $workspaceId);
        $workspace = $this->workspaces->find($workspaceId) ?? throw NotFoundException::workspace();
        $limit = $workspace->plan()->sourcesPerWorkspace();
        if (count($this->repositories->all($workspaceId)) >= $limit) {
            throw LimitReachedException::for('sources per workspace', $limit);
        }
        $repository = new GitRepository(
            GitRepositoryId::generate(),
            $workspaceId,
            $name,
            $provider,
            $url,
            $baseBranch,
            $secretId,
            privacyMode: $privacyMode,
        );
        if ($this->repositories->findByName($workspaceId, $repository->name()) !== null) {
            throw ConflictException::duplicateName('repository');
        }
        if ($secretId !== null) {
            $this->secrets->findForRepository($repository, $secretId) ?? throw NotFoundException::secret();
        }

        $this->repositories->add($repository);

        return $repository;
    }
}
