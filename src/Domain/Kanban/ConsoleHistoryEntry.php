<?php

declare(strict_types=1);

namespace App\Domain\Kanban;

final readonly class ConsoleHistoryEntry
{
    public function __construct(private IssueComment $comment, private int $seq)
    {
    }

    public function comment(): IssueComment
    {
        return $this->comment;
    }

    public function cursor(): ConsoleHistoryCursor
    {
        return ConsoleHistoryCursor::fromEntry($this);
    }

    public function belongsToAnchor(ConsoleHistoryCursor $cursor): bool
    {
        return $cursor->matches($this);
    }

    public function sequence(): int
    {
        return $this->seq;
    }
}
