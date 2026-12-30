<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Application\Tenancy\WorkspaceGuard;
use App\Domain\Contract\Kanban\IssueRepository;
use App\Domain\Contract\Vcs\GitRepositories;
use App\Domain\Exception\NotFoundException;
use App\Domain\Kanban\IssueKey;
use App\Domain\Security\CredentialAddress;
use App\Domain\Security\CredentialScopeType;
use App\Domain\Tenancy\User;
use App\Domain\Vcs\GitRepositoryId;

final readonly class CredentialScopeGuard
{
    public function __construct(
        private WorkspaceGuard $guard,
        private GitRepositories $repositories,
        private IssueRepository $issues,
    ) {
    }

    public function authorize(User $actor, CredentialAddress $address): void
    {
        if ($address->scope()->type() === CredentialScopeType::Issue) {
            $this->authorizeIssue($actor, $address);

            return;
        }

        $this->guard->assertManager($actor, $address->workspaceId());
        if ($address->scope()->type() === CredentialScopeType::Source) {
            $this->assertRepository($address);
        }
    }

    private function authorizeIssue(User $actor, CredentialAddress $address): void
    {
        $this->guard->assertMember($actor, $address->workspaceId());
        $key = new IssueKey($address->scope()->ownerId());
        $this->issues->find($address->workspaceId(), $key) ?? throw NotFoundException::issue();
    }

    private function assertRepository(CredentialAddress $address): void
    {
        $repositoryId = new GitRepositoryId($address->scope()->ownerId());
        $this->repositories->find($address->workspaceId(), $repositoryId)
            ?? throw NotFoundException::repository();
    }
}
