<?php

declare(strict_types=1);

namespace App\Domain\Kanban;

final readonly class IssueHierarchy
{
    /**
     * @param list<Issue> $ancestors
     * @param list<Issue> $children
     */
    public function __construct(
        private array $ancestors,
        private array $children,
    ) {
    }

    /** @return list<Issue> */
    public function ancestors(): array
    {
        return $this->ancestors;
    }

    /** @return list<Issue> */
    public function children(): array
    {
        return $this->children;
    }
}
