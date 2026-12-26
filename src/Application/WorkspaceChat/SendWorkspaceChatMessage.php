<?php

declare(strict_types=1);

namespace App\Application\WorkspaceChat;

use App\Application\Tenancy\WorkspaceGuard;
use App\Domain\Tenancy\User;
use App\Domain\Tenancy\WorkspaceId;
use App\Domain\WorkspaceChat\WorkspaceChatBody;
use App\Domain\WorkspaceChat\WorkspaceChatMessage;
use App\Domain\WorkspaceChat\WorkspaceChatMessageId;
use App\Domain\WorkspaceChat\WorkspaceChatMessageRepository;
use DateTimeImmutable;
use DateTimeZone;

final readonly class SendWorkspaceChatMessage
{
    public function __construct(
        private WorkspaceChatMessageRepository $messages,
        private WorkspaceGuard $guard,
    ) {
    }

    public function execute(User $actor, WorkspaceId $workspaceId, string $body): WorkspaceChatMessage
    {
        $this->guard->assertMember($actor, $workspaceId);
        $message = new WorkspaceChatMessage(
            WorkspaceChatMessageId::generate(),
            $workspaceId,
            $this->authorName($actor),
            WorkspaceChatBody::fromString($body),
            new DateTimeImmutable('now', new DateTimeZone('UTC')),
        );
        $this->messages->add($message);

        return $message;
    }

    private function authorName(User $actor): string
    {
        $displayName = $actor->displayName();

        return $displayName === '' ? $actor->login()->value() : $displayName;
    }
}
