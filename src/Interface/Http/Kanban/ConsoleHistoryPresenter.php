<?php

declare(strict_types=1);

namespace App\Interface\Http\Kanban;

use App\Domain\Kanban\ConsoleHistoryEntry;
use App\Domain\Kanban\ConsoleHistoryPage;
use DateTimeZone;

final class ConsoleHistoryPresenter
{
    /** @return array<string, mixed> */
    public function present(ConsoleHistoryPage $page): array
    {
        return [
            'messages' => $this->messages($page),
            'hasOlder' => $page->hasOlder(),
            'hasNewer' => $page->hasNewer(),
            'olderCursor' => $page->olderCursor()?->encode(),
            'newerCursor' => $page->newerCursor()?->encode(),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function messages(ConsoleHistoryPage $page): array
    {
        return array_map(function (ConsoleHistoryEntry $entry): array {
            $comment = $entry->comment();

            return [
                'id' => $comment->id()->value(),
                'actor' => $comment->author(),
                'text' => $comment->body(),
                'at' => $comment->createdAt()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'),
            ];
        }, $page->entries());
    }
}
