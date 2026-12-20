<?php

declare(strict_types=1);

namespace App\Interface\Http\Kanban;

use App\Application\Kanban\ArchiveIssue;
use App\Application\Kanban\AttachRepository;
use App\Application\Kanban\CommentIssue;
use App\Application\Kanban\CreateIssue;
use App\Application\Kanban\ListIssueComments;
use App\Application\Kanban\ListIssueEvents;
use App\Application\Kanban\ListIssues;
use App\Application\Kanban\MoveIssue;
use App\Application\Kanban\ReadIssue;
use App\Application\Kanban\ReadIssueHierarchy;
use App\Application\Kanban\ResolveWorkdirs;
use App\Application\Tenancy\ReadWorkspace;
use App\Application\Kanban\UpdateIssue;
use App\Application\Runner\MergePullRequest;
use App\Application\Security\ReadCurrentUser;
use App\Domain\Kanban\BoardId;
use App\Domain\Kanban\Issue;
use App\Domain\Kanban\IssueKey;
use App\Domain\Kanban\IssueTypeId;
use App\Domain\Kanban\StatusId;
use App\Domain\Exception\ValidationException;
use App\Domain\Kanban\Workdir;
use App\Domain\Tenancy\User;
use App\Domain\Tenancy\WorkspaceId;
use App\Domain\Vcs\GitRepositoryId;
use App\Interface\Http\BearerToken;
use App\Interface\Http\JsonResponder;
use App\Interface\Http\Tenancy\JsonBody;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final readonly class IssueController
{
    public function __construct(
        private ReadCurrentUser $currentUser,
        private ReadWorkspace $readWorkspace,
        private ListIssues $listIssues,
        private CreateIssue $createIssue,
        private ReadIssue $readIssue,
        private ReadIssueHierarchy $readIssueHierarchy,
        private UpdateIssue $updateIssue,
        private MoveIssue $moveIssue,
        private CommentIssue $commentIssue,
        private ListIssueComments $listComments,
        private ListIssueEvents $listEvents,
        private AttachRepository $attachRepository,
        private ResolveWorkdirs $resolveWorkdirs,
        private IssuePresenter $presenter,
        private WorkdirPresenter $bindingPresenter,
        private IssueCommentPresenter $commentPresenter,
        private IssueEventPresenter $eventPresenter,
        private MergePullRequest $mergePullRequest,
        private ArchiveIssue $archiveIssue,
        private JsonResponder $responder,
    ) {
    }

    public function list(ServerRequestInterface $request, WorkspaceId $workspaceId): ResponseInterface
    {
        $user = $this->currentUser->execute(BearerToken::fromRequest($request));
        $query = $request->getQueryParams();
        $boardId = is_string($query['boardId'] ?? null)
            ? new BoardId((string) ($query['boardId'] ?? ''))
            : null;
        $text = is_string($query['q'] ?? null) ? (string) $query['q'] : null;
        $backlog = ($query['scope'] ?? null) === 'backlog';
        $includeArchived = filter_var($query['includeArchived'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $issues = $this->listIssues->execute($user, $workspaceId, $boardId, $text, $backlog, $includeArchived);
        $issues = array_slice($issues, 0, 100);

        return $this->responder->respond([
            'issues' => $this->presenter->presentMany(
                $issues,
                $this->resolveWorkdirs->execute($user, $workspaceId, $issues),
            ),
        ]);
    }

    public function create(ServerRequestInterface $request, WorkspaceId $workspaceId): ResponseInterface
    {
        $user = $this->currentUser->execute(BearerToken::fromRequest($request));
        $workspace = $this->readWorkspace->execute($user, $workspaceId);
        $body = JsonBody::from($request);
        $status = JsonBody::string($body, 'statusId');
        $issue = $this->createIssue->execute(
            $user,
            $workspaceId,
            $workspace->prefix(),
            new IssueTypeId(JsonBody::string($body, 'issueTypeId') ?? ''),
            $status === null || $status === '' ? null : new StatusId($status),
            JsonBody::string($body, 'summary') ?? '',
            JsonBody::string($body, 'description') ?? '',
            JsonBody::string($body, 'assigneeId'),
            $this->fieldValues($body),
            $this->parentKeyFrom($body),
            $this->repositoryIdFrom($body),
        );

        return $this->responder->respond([
            'issue' => $this->presenter->present($issue, $this->binding($user, $workspaceId, $issue)),
        ], 201);
    }

    public function show(
        ServerRequestInterface $request,
        WorkspaceId $workspaceId,
        IssueKey $key,
    ): ResponseInterface {
        $user = $this->currentUser->execute(BearerToken::fromRequest($request));
        $issue = $this->readIssue->execute($user, $workspaceId, $key);
        $hierarchy = $this->readIssueHierarchy->execute($workspaceId, $key);

        return $this->responder->respond([
            'issue' => $this->presenter->present($issue, $this->binding($user, $workspaceId, $issue)),
            'comments' => $this->commentPresenter->presentMany($this->listComments->execute($user, $workspaceId, $key)),
            'history' => $this->eventPresenter->presentMany($this->listEvents->execute($user, $workspaceId, $key)),
            'ancestors' => $this->presenter->presentReferences($hierarchy->ancestors()),
            'children' => $this->presenter->presentReferences($hierarchy->children()),
        ]);
    }

    public function update(
        ServerRequestInterface $request,
        WorkspaceId $workspaceId,
        IssueKey $key,
    ): ResponseInterface {
        $user = $this->currentUser->execute(BearerToken::fromRequest($request));
        $body = JsonBody::from($request);
        $issue = $this->updateIssue->execute(
            $user,
            $workspaceId,
            $key,
            JsonBody::string($body, 'summary'),
            JsonBody::string($body, 'description'),
            array_key_exists('assigneeId', $body),
            JsonBody::string($body, 'assigneeId'),
            array_key_exists('blocked', $body),
            JsonBody::boolean($body, 'blocked'),
            array_key_exists('fields', $body),
            $this->fieldValues($body),
            array_key_exists('readyToMerge', $body),
            JsonBody::boolean($body, 'readyToMerge'),
            array_key_exists('parentKey', $body),
            $this->parentKeyFrom($body),
        );

        return $this->responder->respond([
            'issue' => $this->presenter->present($issue, $this->binding($user, $workspaceId, $issue)),
        ]);
    }

    public function move(
        ServerRequestInterface $request,
        WorkspaceId $workspaceId,
        IssueKey $key,
    ): ResponseInterface {
        $user = $this->currentUser->execute(BearerToken::fromRequest($request));
        $body = JsonBody::from($request);
        $position = JsonBody::integer($body, 'position');
        $issue = $this->moveIssue->execute(
            $user,
            $workspaceId,
            $key,
            new StatusId(JsonBody::string($body, 'statusId') ?? ''),
            $position,
            $this->budgetCentsFrom($body),
        );

        return $this->responder->respond([
            'issue' => $this->presenter->present($issue, $this->binding($user, $workspaceId, $issue)),
        ]);
    }

    public function archive(
        ServerRequestInterface $request,
        WorkspaceId $workspaceId,
        IssueKey $key,
    ): ResponseInterface {
        return $this->setArchived($request, $workspaceId, $key, true);
    }

    public function restore(
        ServerRequestInterface $request,
        WorkspaceId $workspaceId,
        IssueKey $key,
    ): ResponseInterface {
        return $this->setArchived($request, $workspaceId, $key, false);
    }

    private function setArchived(
        ServerRequestInterface $request,
        WorkspaceId $workspaceId,
        IssueKey $key,
        bool $archived,
    ): ResponseInterface {
        $user = $this->currentUser->execute(BearerToken::fromRequest($request));
        $issue = $this->archiveIssue->execute($user, $workspaceId, $key, $archived);

        return $this->responder->respond([
            'issue' => $this->presenter->present($issue, $this->binding($user, $workspaceId, $issue)),
        ]);
    }

    public function merge(
        ServerRequestInterface $request,
        WorkspaceId $workspaceId,
        IssueKey $key,
    ): ResponseInterface {
        $user = $this->currentUser->execute(BearerToken::fromRequest($request));
        $body = JsonBody::from($request);
        $result = $this->mergePullRequest->execute(
            $user,
            $workspaceId,
            $key,
            JsonBody::string($body, 'method') ?? 'merge',
        );

        return $this->responder->respond([
            'issue' => $this->presenter->present($result['issue'], $this->binding($user, $workspaceId, $result['issue'])),
            'merge' => $result['merge'],
        ]);
    }

    public function mergeState(
        ServerRequestInterface $request,
        WorkspaceId $workspaceId,
        IssueKey $key,
    ): ResponseInterface {
        $user = $this->currentUser->execute(BearerToken::fromRequest($request));

        return $this->responder->respond([
            'merge' => $this->mergePullRequest->state($user, $workspaceId, $key),
        ]);
    }

    public function attach(
        ServerRequestInterface $request,
        WorkspaceId $workspaceId,
        IssueKey $key,
    ): ResponseInterface {
        $user = $this->currentUser->execute(BearerToken::fromRequest($request));
        $body = JsonBody::from($request);
        $binding = $this->attachRepository->execute(
            $user,
            $workspaceId,
            $key,
            new GitRepositoryId(JsonBody::string($body, 'repositoryId') ?? ''),
        );

        return $this->responder->respond(['binding' => $this->bindingPresenter->present($binding)]);
    }

    public function comment(
        ServerRequestInterface $request,
        WorkspaceId $workspaceId,
        IssueKey $key,
    ): ResponseInterface {
        $user = $this->currentUser->execute(BearerToken::fromRequest($request));
        $body = JsonBody::from($request);
        $comment = $this->commentIssue->execute(
            $user,
            $workspaceId,
            $key,
            JsonBody::string($body, 'body') ?? '',
        );

        return $this->responder->respond(['comment' => $this->commentPresenter->present($comment)], 201);
    }

    public function comments(
        ServerRequestInterface $request,
        WorkspaceId $workspaceId,
        IssueKey $key,
    ): ResponseInterface {
        $user = $this->currentUser->execute(BearerToken::fromRequest($request));

        return $this->responder->respond([
            'comments' => $this->commentPresenter->presentMany($this->listComments->execute($user, $workspaceId, $key)),
        ]);
    }

    public function events(
        ServerRequestInterface $request,
        WorkspaceId $workspaceId,
        IssueKey $key,
    ): ResponseInterface {
        $user = $this->currentUser->execute(BearerToken::fromRequest($request));

        return $this->responder->respond([
            'events' => $this->eventPresenter->presentMany($this->listEvents->execute($user, $workspaceId, $key)),
        ]);
    }

    /**
     * @param array<array-key, mixed> $body
     * @return array<string, mixed>
     */
    private function fieldValues(array $body): array
    {
        $raw = $body['fields'] ?? null;
        if (!is_array($raw)) {
            return [];
        }

        /** @var array<string, mixed> $raw */
        return $raw;
    }

    private function binding(User $user, WorkspaceId $workspaceId, Issue $issue): ?Workdir
    {
        $workdirId = $issue->workdirId();
        if ($workdirId === null) {
            return null;
        }

        return $this->resolveWorkdirs->execute($user, $workspaceId, [$issue])[$workdirId->value()] ?? null;
    }

    /** @param array<array-key, mixed> $body */
    private function parentKeyFrom(array $body): ?IssueKey
    {
        $value = JsonBody::string($body, 'parentKey');

        return $value === null || $value === '' ? null : new IssueKey($value);
    }

    /** @param array<array-key, mixed> $body */
    private function repositoryIdFrom(array $body): ?GitRepositoryId
    {
        $value = JsonBody::string($body, 'repositoryId');

        return $value === null || $value === '' ? null : new GitRepositoryId($value);
    }

    /** @param array<array-key, mixed> $body */
    private function budgetCentsFrom(array $body): ?int
    {
        if (! array_key_exists('budget', $body)) {
            return null;
        }
        $budget = JsonBody::object($body, 'budget');
        if ($budget === null || ! array_key_exists('approvedUsdt', $budget)) {
            throw new ValidationException('budget', 'budget.approvedUsdt is required.');
        }
        /** @var mixed $value */
        $value = $budget['approvedUsdt'];
        $text = is_string($value) ? trim($value) : (is_int($value) || is_float($value) ? number_format((float) $value, 2, '.', '') : '');
        if (! preg_match('/^\d+(\.\d{1,2})?$/', $text)) {
            throw new ValidationException('budget', 'budget.approvedUsdt must be a positive USDT amount with up to two decimals.');
        }
        $parts = explode('.', $text);
        $cents = ((int) $parts[0]) * 100 + (int) str_pad($parts[1] ?? '0', 2, '0');
        if ($cents <= 0) {
            throw new ValidationException('budget', 'budget.approvedUsdt must be greater than zero.');
        }

        return $cents;
    }
}
