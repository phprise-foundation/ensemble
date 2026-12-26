<?php

declare(strict_types=1);

namespace App\Interface\Http\Tenancy;

use App\Domain\WorkspaceChat\WorkspaceChatMessage;

final class WorkspaceChatMessagePresenter
{
    /** @return array<string, mixed> */
    public function present(WorkspaceChatMessage $message): array
    {
        return [
            'id' => $message->id()->value(),
            'author' => $message->author(),
            'body' => $message->body()->value(),
            'createdAt' => $message->createdAt()->format(DATE_ATOM),
        ];
    }

    /**
     * @param list<WorkspaceChatMessage> $messages
     * @return list<array<string, mixed>>
     */
    public function presentMany(array $messages): array
    {
        return array_map(fn(WorkspaceChatMessage $message): array => $this->present($message), $messages);
    }
}
