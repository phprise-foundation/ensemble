<?php

declare(strict_types=1);

namespace App\Interface\Http\Tenancy;

use App\Application\Security\ReadCurrentUser;
use App\Application\WorkspaceChat\ListWorkspaceChatMessages;
use App\Application\WorkspaceChat\SendWorkspaceChatMessage;
use App\Domain\Tenancy\WorkspaceId;
use App\Interface\Http\BearerToken;
use App\Interface\Http\JsonResponder;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final readonly class WorkspaceChatController
{
    public function __construct(
        private ReadCurrentUser $currentUser,
        private ListWorkspaceChatMessages $listMessages,
        private SendWorkspaceChatMessage $sendMessage,
        private WorkspaceChatMessagePresenter $presenter,
        private JsonResponder $responder,
    ) {
    }

    public function messages(ServerRequestInterface $request, WorkspaceId $workspaceId): ResponseInterface
    {
        $user = $this->currentUser->execute(BearerToken::fromRequest($request));
        $page = $this->listMessages->execute($user, $workspaceId, $this->queryBefore($request));

        return $this->responder->respond([
            'messages' => $this->presenter->presentMany($page->messages()),
            'hasOlder' => $page->hasOlder(),
            'olderCursor' => $page->olderCursor()?->value(),
        ]);
    }

    public function send(ServerRequestInterface $request, WorkspaceId $workspaceId): ResponseInterface
    {
        $user = $this->currentUser->execute(BearerToken::fromRequest($request));
        $body = JsonBody::from($request);
        $message = $this->sendMessage->execute(
            $user,
            $workspaceId,
            JsonBody::string($body, 'body') ?? '',
        );

        return $this->responder->respond(['message' => $this->presenter->present($message)], 201);
    }

    private function queryBefore(ServerRequestInterface $request): ?string
    {
        /** @var array<string, mixed> $params */
        $params = $request->getQueryParams();
        /** @var mixed $value */
        $value = $params['before'] ?? null;
        if ($value === null) {
            return null;
        }

        return is_string($value) ? $value : '';
    }
}
