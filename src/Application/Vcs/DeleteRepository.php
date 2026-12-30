<?php

declare(strict_types=1);

namespace App\Application\Vcs;

use App\Application\Tenancy\WorkspaceGuard;
use App\Domain\Contract\Security\ScopedCredentialRepository;
use App\Domain\Contract\Tenancy\UnitOfWork;
use App\Domain\Contract\Vcs\GitRepositories;
use App\Domain\Exception\NotFoundException;
use App\Domain\Security\CredentialAddress;
use App\Domain\Tenancy\User;
use App\Domain\Tenancy\WorkspaceId;
use App\Domain\Vcs\GitRepository;
use App\Domain\Vcs\GitRepositoryId;

final readonly class DeleteRepository
{
    public function __construct(
        private GitRepositories $repositories,
        private ScopedCredentialRepository $secrets,
        private UnitOfWork $unitOfWork,
        private WorkspaceGuard $guard,
    ) {
    }

    public function execute(User $actor, WorkspaceId $workspaceId, GitRepositoryId $id): void
    {
        $this->guard->assertManager($actor, $workspaceId);
        $repository = $this->repositories->find($workspaceId, $id) ?? throw NotFoundException::repository();
        $this->unitOfWork->run(fn(): null => $this->remove($repository));
    }

    private function remove(GitRepository $repository): null
    {
        $address = CredentialAddress::source($repository->workspaceId(), $repository->id());
        foreach ($this->secrets->all($address) as $credential) {
            $this->secrets->delete($credential);
        }
        $this->repositories->delete($repository);

        return null;
    }
}
