<?php

declare(strict_types=1);

namespace App\Application\Kanban;

use App\Domain\Contract\Kanban\FieldDefinitionRepository;
use App\Domain\Contract\Kanban\IssueTypeRepository;
use App\Domain\Contract\Tenancy\WorkspaceRepository;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Domain\Kanban\Issue;
use App\Domain\Kanban\IssueType;
use App\Domain\Kanban\Slug;
use App\Domain\Security\PasswordHash;
use App\Domain\Tenancy\Login;
use App\Domain\Tenancy\User;
use App\Domain\Tenancy\UserId;

/** @psalm-api */
final readonly class CreateChildIssue
{
    public function __construct(
        private IssueTypeRepository $issueTypes,
        private WorkspaceRepository $workspaces,
        private FieldDefinitionRepository $fields,
        private CreateIssue $createIssue,
    ) {
    }

    /** @param array<string, mixed> $fieldValues */
    public function execute(
        Issue $parent,
        string $typeKey,
        string $summary,
        string $description,
        ?string $assigneeId,
        array $fieldValues,
        string $agentName,
    ): Issue {
        $parentType = $this->issueTypes->find($parent->workspaceId(), $parent->issueTypeId())
            ?? throw NotFoundException::issueType();
        $childType = $this->childType($parent->workspaceId(), $parentType, $typeKey);
        $allowed = array_map(
            static fn(\App\Domain\Kanban\FieldDefinition $definition): string => $definition->key()->value(),
            $this->fields->forIssueType($parent->workspaceId(), $childType->id()),
        );
        $fieldValues = array_intersect_key($fieldValues, array_flip($allowed));
        $workspace = $this->workspaces->find($parent->workspaceId()) ?? throw NotFoundException::workspace();
        $login = new Login('agent-' . substr(Slug::fromName($agentName)->value(), 0, 26));
        $actor = new User(
            UserId::generate(),
            $login,
            new PasswordHash('system'),
            $agentName,
            null,
            '#333333',
            admin: true,
        );

        return $this->createIssue->execute(
            $actor,
            $parent->workspaceId(),
            $workspace->prefix(),
            $childType->id(),
            null,
            $summary,
            $description,
            $assigneeId,
            $fieldValues,
            $parent->key(),
        );
    }

    private function childType(\App\Domain\Tenancy\WorkspaceId $workspaceId, IssueType $parentType, string $typeKey): IssueType
    {
        $expectedLevel = $parentType->level()->value() + 1;
        foreach ($this->issueTypes->forWorkspace($workspaceId) as $type) {
            if ($type->key()->value() !== $typeKey) {
                continue;
            }
            if ($type->level()->value() !== $expectedLevel) {
                throw new ValidationException('type', 'The child issue type must be exactly one level below the parent.');
            }

            return $type;
        }

        throw new ValidationException('type', 'Unknown child issue type: ' . $typeKey);
    }
}
