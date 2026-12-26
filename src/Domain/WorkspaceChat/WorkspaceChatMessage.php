<?php

declare(strict_types=1);

namespace App\Domain\WorkspaceChat;

use App\Domain\Exception\ValidationException;
use App\Domain\Tenancy\WorkspaceId;
use DateTimeImmutable;
use DateTimeZone;

final readonly class WorkspaceChatMessage
{
    public function __construct(
        private WorkspaceChatMessageId $id,
        private WorkspaceId $workspaceId,
        private string $author,
        private WorkspaceChatBody $body,
        private DateTimeImmutable $createdAt,
    ) {
        self::assertAuthor($author);
    }

    public function id(): WorkspaceChatMessageId
    {
        return $this->id;
    }

    public function workspaceId(): WorkspaceId
    {
        return $this->workspaceId;
    }

    public function author(): string
    {
        return $this->author;
    }

    public function body(): WorkspaceChatBody
    {
        return $this->body;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt->setTimezone(new DateTimeZone('UTC'));
    }

    private static function assertAuthor(string $author): void
    {
        if (trim($author) === '' || mb_strlen($author, 'UTF-8') > 255) {
            throw new ValidationException('author', 'Author must have 1 to 255 characters.');
        }
    }
}
