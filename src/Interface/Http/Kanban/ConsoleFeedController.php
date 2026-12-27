<?php

declare(strict_types=1);

namespace App\Interface\Http\Kanban;

use App\Application\Kanban\ReadConsoleFeed;
use App\Application\Security\ReadCurrentUser;
use App\Domain\Exception\ValidationException;
use App\Domain\Kanban\CommentCursor;
use App\Domain\Tenancy\WorkspaceId;
use App\Interface\Http\BearerToken;
use App\Interface\Http\JsonResponder;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final readonly class ConsoleFeedController
{
    public function __construct(
        private ReadCurrentUser $currentUser,
        private ReadConsoleFeed $readFeed,
        private IssueCommentPresenter $presenter,
        private JsonResponder $responder,
    ) {
    }

    public function feed(ServerRequestInterface $request, WorkspaceId $workspaceId): ResponseInterface
    {
        $user = $this->currentUser->execute(BearerToken::fromRequest($request));
        $feed = $this->readFeed->execute($user, $workspaceId, $this->cursor($request));

        return $this->responder->respond([
            'comments' => $this->presenter->presentMany($feed->comments()),
            'cursor' => $feed->cursor()->value(),
        ]);
    }

    private function cursor(ServerRequestInterface $request): ?CommentCursor
    {
        $query = $request->getQueryParams();
        if (!array_key_exists('after', $query)) {
            return null;
        }
        $value = $query['after'];
        if (!is_string($value)) {
            throw new ValidationException('after', 'Invalid cursor.');
        }

        return CommentCursor::fromString($value);
    }
}
