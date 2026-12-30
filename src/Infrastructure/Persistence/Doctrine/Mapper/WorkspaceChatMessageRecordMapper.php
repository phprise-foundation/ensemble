<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Mapper;

use App\Domain\Tenancy\WorkspaceId;
use App\Domain\WorkspaceChat\WorkspaceChatBody;
use App\Domain\WorkspaceChat\WorkspaceChatMessage;
use App\Domain\WorkspaceChat\WorkspaceChatMessageId;
use App\Infrastructure\Persistence\Doctrine\Entity\WorkspaceChatMessageRecord;

final class WorkspaceChatMessageRecordMapper
{
    public function toDomain(WorkspaceChatMessageRecord $record): WorkspaceChatMessage
    {
        return new WorkspaceChatMessage(
            new WorkspaceChatMessageId($record->id()),
            new WorkspaceId($record->workspaceId()),
            $record->authorName(),
            WorkspaceChatBody::fromString($record->body()),
            $record->createdAt(),
        );
    }

    public function newRecord(WorkspaceChatMessage $message): WorkspaceChatMessageRecord
    {
        return new WorkspaceChatMessageRecord(
            $message->id()->value(),
            $message->workspaceId()->value(),
            $message->author(),
            $message->body()->value(),
            $message->createdAt(),
        );
    }
}
