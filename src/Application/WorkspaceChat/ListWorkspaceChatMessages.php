<?php

declare(strict_types=1);

namespace App\Application\WorkspaceChat;

use App\Application\Tenancy\WorkspaceGuard;
use App\Domain\Exception\ValidationException;
use App\Domain\Tenancy\User;
use App\Domain\Tenancy\WorkspaceId;
use App\Domain\WorkspaceChat\WorkspaceChatMessage;
use App\Domain\WorkspaceChat\WorkspaceChatMessageId;
use App\Domain\WorkspaceChat\WorkspaceChatMessageRepository;
use App\Domain\WorkspaceChat\WorkspaceChatPage;
use InvalidArgumentException;

final readonly class ListWorkspaceChatMessages
{
    private const PAGE_SIZE = 20;
    private const QUERY_LIMIT = self::PAGE_SIZE + 1;

    public function __construct(
        private WorkspaceChatMessageRepository $messages,
        private WorkspaceGuard $guard,
    ) {
    }

    public function execute(User $actor, WorkspaceId $workspaceId, ?string $before): WorkspaceChatPage
    {
        $this->guard->assertMember($actor, $workspaceId);
        $cursor = $this->cursor($workspaceId, $before);
        $records = $this->records($workspaceId, $cursor);
        $hasOlder = count($records) > self::PAGE_SIZE;
        $messages = array_reverse(array_slice($records, 0, self::PAGE_SIZE));

        return new WorkspaceChatPage(
            $messages,
            $hasOlder,
            $this->olderCursor($hasOlder, $messages),
        );
    }

    private function cursor(WorkspaceId $workspaceId, ?string $before): ?WorkspaceChatMessageId
    {
        if ($before === null) {
            return null;
        }
        $messageId = $this->messageId($before);
        if ($this->messages->find($workspaceId, $messageId) === null) {
            throw new ValidationException('before', 'Message cursor was not found.');
        }

        return $messageId;
    }

    private function messageId(string $before): WorkspaceChatMessageId
    {
        try {
            return new WorkspaceChatMessageId($before);
        } catch (InvalidArgumentException) {
            throw new ValidationException('before', 'Invalid message cursor.');
        }
    }

    /** @return list<WorkspaceChatMessage> */
    private function records(WorkspaceId $workspaceId, ?WorkspaceChatMessageId $cursor): array
    {
        if ($cursor === null) {
            return $this->messages->latestFirst($workspaceId, self::QUERY_LIMIT);
        }

        return $this->messages->beforeLatestFirst($workspaceId, $cursor, self::QUERY_LIMIT);
    }

    /** @param list<WorkspaceChatMessage> $messages */
    private function olderCursor(bool $hasOlder, array $messages): ?WorkspaceChatMessageId
    {
        if (! $hasOlder) {
            return null;
        }
        $oldest = reset($messages);

        return $oldest instanceof WorkspaceChatMessage ? $oldest->id() : null;
    }
}
