<?php

declare(strict_types=1);

namespace App\Domain\Kanban;

final readonly class ConsoleHistoryPage
{
    /** @param list<ConsoleHistoryEntry> $entries */
    public function __construct(
        private array $entries,
        private bool $hasOlder,
        private bool $hasNewer,
    ) {
    }

    /** @return list<ConsoleHistoryEntry> */
    public function entries(): array
    {
        return $this->entries;
    }

    public function hasOlder(): bool
    {
        return $this->hasOlder;
    }

    public function hasNewer(): bool
    {
        return $this->hasNewer;
    }

    public function olderCursor(): ?ConsoleHistoryCursor
    {
        $first = $this->entries[0] ?? null;

        return $first === null ? null : $first->cursor();
    }

    public function newerCursor(): ?ConsoleHistoryCursor
    {
        $last = null;
        foreach ($this->entries as $entry) {
            $last = $entry;
        }

        return $last?->cursor();
    }
}
