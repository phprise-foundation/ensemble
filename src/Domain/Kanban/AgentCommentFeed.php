<?php

declare(strict_types=1);

namespace App\Domain\Kanban;

final readonly class AgentCommentFeed
{
    /** @param list<IssueComment> $comments */
    public function __construct(
        private array $comments,
        private CommentCursor $cursor,
    ) {
    }

    public static function empty(): self
    {
        return new self([], CommentCursor::zero());
    }

    /** @return list<IssueComment> */
    public function comments(): array
    {
        return $this->comments;
    }

    public function cursor(): CommentCursor
    {
        return $this->cursor;
    }
}
