<?php

declare(strict_types=1);

namespace App\Domain\Security;

use App\Domain\Kanban\IssueKey;
use App\Domain\Tenancy\WorkspaceId;
use App\Domain\Vcs\GitRepositoryId;

final readonly class CredentialAddress
{
    public function __construct(
        private WorkspaceId $workspaceId,
        private CredentialScope $scope,
    ) {
    }

    public static function workspace(WorkspaceId $workspaceId): self
    {
        return new self($workspaceId, CredentialScope::workspace($workspaceId));
    }

    public static function source(WorkspaceId $workspaceId, GitRepositoryId $repositoryId): self
    {
        return new self($workspaceId, CredentialScope::source($repositoryId));
    }

    public static function issue(WorkspaceId $workspaceId, IssueKey $issueKey): self
    {
        return new self($workspaceId, CredentialScope::issue($issueKey));
    }

    public function workspaceId(): WorkspaceId
    {
        return $this->workspaceId;
    }

    public function scope(): CredentialScope
    {
        return $this->scope;
    }
}
