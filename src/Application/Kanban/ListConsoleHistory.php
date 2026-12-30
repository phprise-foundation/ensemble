<?php

declare(strict_types=1);

namespace App\Application\Kanban;

use App\Application\Tenancy\WorkspaceGuard;
use App\Domain\Contract\Kanban\IssueCommentRepository;
use App\Domain\Exception\AccessDeniedException;
use App\Domain\Exception\NotFoundException;
use App\Domain\Kanban\ConsoleHistoryCursor;
use App\Domain\Kanban\ConsoleHistoryEntry;
use App\Domain\Kanban\ConsoleHistoryPage;
use App\Domain\Tenancy\User;
use App\Domain\Tenancy\WorkspaceId;

final readonly class ListConsoleHistory
{
    private const PAGE_SIZE = 10;

    public function __construct(
        private IssueCommentRepository $comments,
        private WorkspaceGuard $guard,
    ) {
    }

    public function execute(User $user, WorkspaceId $workspaceId, ?string $before, ?string $after): ConsoleHistoryPage
    {
        $this->assertMember($user, $workspaceId);
        if ($before !== null && $after !== null) {
            throw NotFoundException::consoleHistory();
        }
        $cursor = ConsoleHistoryCursor::decode($before ?? $after, $workspaceId);
        if ($cursor !== null && ! $this->comments->hasConsoleAnchor($workspaceId, $cursor)) {
            throw NotFoundException::consoleHistory();
        }

        return match (true) {
            $before !== null => $this->olderPage($workspaceId, $cursor),
            $after !== null => $this->newerPage($workspaceId, $cursor),
            default => $this->latestPage($workspaceId),
        };
    }

    private function assertMember(User $user, WorkspaceId $workspaceId): void
    {
        try {
            $this->guard->assertMember($user, $workspaceId);
        } catch (AccessDeniedException|NotFoundException) {
            throw NotFoundException::consoleHistory();
        }
    }

    private function latestPage(WorkspaceId $workspaceId): ConsoleHistoryPage
    {
        $entries = $this->comments->consoleLatest($workspaceId);
        $hasOlder = count($entries) > self::PAGE_SIZE;
        $page = array_reverse(array_slice($entries, 0, self::PAGE_SIZE));

        return new ConsoleHistoryPage($page, $hasOlder, false);
    }

    private function olderPage(WorkspaceId $workspaceId, ?ConsoleHistoryCursor $cursor): ConsoleHistoryPage
    {
        $anchor = $cursor ?? throw NotFoundException::consoleHistory();
        $entries = $this->comments->consoleBefore($workspaceId, $anchor);
        $hasOlder = count($entries) > self::PAGE_SIZE;
        $page = array_reverse(array_slice($entries, 0, self::PAGE_SIZE));

        return new ConsoleHistoryPage($page, $hasOlder, true);
    }

    private function newerPage(WorkspaceId $workspaceId, ?ConsoleHistoryCursor $cursor): ConsoleHistoryPage
    {
        $anchor = $cursor ?? throw NotFoundException::consoleHistory();
        $entries = $this->comments->consoleAfter($workspaceId, $anchor);
        $hasNewer = count($entries) > self::PAGE_SIZE;
        $page = array_slice($entries, 0, self::PAGE_SIZE);

        return new ConsoleHistoryPage($page, true, $hasNewer);
    }
}
