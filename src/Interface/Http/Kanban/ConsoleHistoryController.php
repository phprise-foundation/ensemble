<?php

declare(strict_types=1);

namespace App\Interface\Http\Kanban;

use App\Application\Kanban\ListConsoleHistory;
use App\Application\Security\ReadCurrentUser;
use App\Domain\Tenancy\WorkspaceId;
use App\Interface\Http\BearerToken;
use App\Interface\Http\JsonResponder;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final readonly class ConsoleHistoryController
{
    public function __construct(
        private ReadCurrentUser $currentUser,
        private ListConsoleHistory $history,
        private ConsoleHistoryPresenter $presenter,
        private JsonResponder $responder,
    ) {
    }

    public function show(ServerRequestInterface $request, WorkspaceId $workspaceId): ResponseInterface
    {
        $user = $this->currentUser->execute(BearerToken::fromRequest($request));
        $params = $request->getQueryParams();
        $cursors = $this->cursors($params);
        $page = $this->history->execute($user, $workspaceId, $cursors[0], $cursors[1]);

        return $this->responder->respond($this->presenter->present($page));
    }

    /**
     * @param array<array-key, mixed> $params
     * @return array{0: ?string, 1: ?string}
     */
    private function cursors(array $params): array
    {
        return [$this->cursorParam($params, 'before'), $this->cursorParam($params, 'after')];
    }

    /** @param array<array-key, mixed> $params */
    private function cursorParam(array $params, string $name): ?string
    {
        if (! array_key_exists($name, $params)) {
            return null;
        }

        /** @var mixed $value */
        $value = $params[$name] ?? null;

        return is_string($value) ? $value : '';
    }
}
