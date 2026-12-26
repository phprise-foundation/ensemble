<?php

declare(strict_types=1);

namespace App\Domain\WorkspaceChat;

final readonly class WorkspaceChatPage
{
    /** @param list<WorkspaceChatMessage> $messages */
    public function __construct(
        private array $messages,
        private bool $hasOlder,
        private ?WorkspaceChatMessageId $olderCursor,
    ) {
    }

    /** @return list<WorkspaceChatMessage> */
    public function messages(): array
    {
        return $this->messages;
    }

    public function hasOlder(): bool
    {
        return $this->hasOlder;
    }

    public function olderCursor(): ?WorkspaceChatMessageId
    {
        return $this->olderCursor;
    }
}
