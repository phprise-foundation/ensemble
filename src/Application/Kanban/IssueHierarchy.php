<?php

declare(strict_types=1);

namespace App\Application\Kanban;

use App\Domain\Kanban\Issue;

/** @psalm-api */
final readonly class IssueHierarchy
{
    /** @param list<Issue> $children */
    public function __construct(
        public Issue $issue,
        public ?Issue $parent,
        public array $children,
    ) {
    }
}
