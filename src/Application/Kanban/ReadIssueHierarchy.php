<?php

declare(strict_types=1);

namespace App\Application\Kanban;

use App\Domain\Contract\Kanban\IssueRepository;
use App\Domain\Kanban\Issue;
use App\Domain\Kanban\IssueHierarchy;
use App\Domain\Kanban\IssueKey;
use App\Domain\Tenancy\WorkspaceId;

final readonly class ReadIssueHierarchy
{
    public function __construct(private IssueRepository $issues)
    {
    }

    public function execute(WorkspaceId $workspaceId, IssueKey $key): IssueHierarchy
    {
        return new IssueHierarchy(
            $this->ancestors($workspaceId, $key),
            $this->children($workspaceId, $key),
        );
    }

    /** @return list<Issue> */
    private function ancestors(WorkspaceId $workspaceId, IssueKey $key): array
    {
        $chain = [];
        $visited = [];
        $current = $this->issues->find($workspaceId, $key)?->parentKey();
        while ($current !== null && !isset($visited[$current->value()])) {
            $visited[$current->value()] = true;
            $ancestor = $this->issues->find($workspaceId, $current);
            $chain[] = $ancestor;
            $current = $ancestor?->parentKey();
        }

        return $this->rootFirst($chain);
    }

    /**
     * @param list<Issue|null> $chain
     * @return list<Issue>
     */
    private function rootFirst(array $chain): array
    {
        $rootFirst = [];
        foreach (array_reverse($chain) as $issue) {
            if ($issue !== null) {
                $rootFirst[] = $issue;
            }
        }

        return $rootFirst;
    }

    /** @return list<Issue> */
    private function children(WorkspaceId $workspaceId, IssueKey $key): array
    {
        $children = $this->issues->forChildren($workspaceId, $key);
        usort(
            $children,
            fn (Issue $left, Issue $right): int => $left->key()->number() <=> $right->key()->number(),
        );

        return $children;
    }
}
