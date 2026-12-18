<?php

declare(strict_types=1);

namespace App\Domain\Security;

use App\Domain\Kanban\IssueKey;
use App\Domain\Tenancy\WorkspaceId;
use App\Domain\Vcs\GitRepositoryId;
use InvalidArgumentException;

final readonly class CredentialScope
{
    public function __construct(
        private CredentialScopeType $type,
        private string $ownerId,
    ) {
        if (trim($ownerId) === '' || mb_strlen($ownerId) > 80) {
            throw new InvalidArgumentException('Credential scope owner id must have 1 to 80 characters.');
        }
    }

    public static function workspace(WorkspaceId $workspaceId): self
    {
        return new self(CredentialScopeType::Workspace, $workspaceId->value());
    }

    public static function source(GitRepositoryId $repositoryId): self
    {
        return new self(CredentialScopeType::Source, $repositoryId->value());
    }

    public static function issue(IssueKey $issueKey): self
    {
        return new self(CredentialScopeType::Issue, $issueKey->value());
    }

    public function type(): CredentialScopeType
    {
        return $this->type;
    }

    public function ownerId(): string
    {
        return $this->ownerId;
    }

    public function equals(self $other): bool
    {
        return $this->type->equals($other->type) && $this->ownerId === $other->ownerId;
    }
}
