<?php

declare(strict_types=1);

namespace App\Domain\WorkspaceChat;

use App\Domain\Tenancy\WorkspaceId;

interface WorkspaceChatMessageRepository
{
    public function add(WorkspaceChatMessage $message): void;

    public function find(WorkspaceId $workspaceId, WorkspaceChatMessageId $messageId): ?WorkspaceChatMessage;

    /** @return list<WorkspaceChatMessage> */
    public function latestFirst(WorkspaceId $workspaceId, int $limit): array;

    /** @return list<WorkspaceChatMessage> */
    public function beforeLatestFirst(
        WorkspaceId $workspaceId,
        WorkspaceChatMessageId $messageId,
        int $limit,
    ): array;
}
