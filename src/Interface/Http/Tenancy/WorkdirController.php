<?php

declare(strict_types=1);

namespace App\Interface\Http\Tenancy;

use App\Application\Kanban\ArchiveWorkdirs;
use App\Application\Security\ReadCurrentUser;
use App\Application\Tenancy\WorkspaceGuard;
use App\Domain\Tenancy\WorkspaceId;
use App\Interface\Http\BearerToken;
use App\Interface\Http\JsonResponder;
use DateTimeImmutable;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final readonly class WorkdirController
{
    public function __construct(
        private ReadCurrentUser $currentUser,
        private WorkspaceGuard $guard,
        private ArchiveWorkdirs $archive,
        private JsonResponder $responder,
    ) {
    }

    public function clean(ServerRequestInterface $request, WorkspaceId $workspaceId): ResponseInterface
    {
        $user = $this->currentUser->execute(BearerToken::fromRequest($request));
        $this->guard->assertManager($user, $workspaceId);
        $report = $this->archive->execute($workspaceId, new DateTimeImmutable(), 7);

        return $this->responder->respond([
            'archived' => $report->archived,
            'skipped' => $report->skipped,
            'failed' => $report->failed,
            'freedBytes' => $report->freedBytes,
        ]);
    }
}
