<?php

declare(strict_types=1);

namespace App\Infrastructure\Runner;

use App\Domain\Contract\Security\WorkspaceSecretRepository;
use App\Domain\Contract\Vcs\GitRepositories;
use App\Domain\Kanban\Workdir;
use App\Domain\Runner\BranchSyncStrategy;
use App\Domain\Runner\CommitMessage;
use App\Domain\Runner\DeliveryPolicy;
use App\Domain\Runner\Outcome;
use App\Domain\Runner\ResolutionStrategy;
use App\Domain\Runner\WorkdirVcs;
use App\Domain\Security\WorkspaceSecretId;
use App\Domain\Tenancy\WorkspaceId;
use App\Domain\Vcs\GitRepository;
use App\Infrastructure\Security\SodiumSecretCipher;
use Override;

final readonly class GitWorkdirVcs implements WorkdirVcs
{
    public function __construct(
        private GitClient $git,
        private GitRepositories $repositories,
        private WorkspaceSecretRepository $secrets,
        private SodiumSecretCipher $cipher,
    ) {
    }

    #[Override]
    public function prepare(Workdir $workdir, string $path): Outcome
    {
        $repository = $this->bound($workdir);
        if ($repository === null) {
            return Outcome::failed(self::unready($workdir));
        }

        return $this->git->ensureClone(
            $repository->url()->value(),
            $repository->baseBranch()->value(),
            $this->branchOr($workdir),
            $path,
            $this->token($repository->workspaceId(), $repository->secretId()),
            $repository->provider(),
        );
    }

    #[Override]
    public function publish(Workdir $workdir, string $path, CommitMessage $message): Outcome
    {
        $repository = $this->bound($workdir);
        if ($repository === null) {
            return Outcome::failed(self::unready($workdir));
        }

        return $this->git->commitAndPush(
            $path,
            $this->branchOr($workdir),
            $this->token($repository->workspaceId(), $repository->secretId()),
            $repository->provider(),
            $message,
        );
    }

    #[Override]
    public function preserve(Workdir $workdir, string $path): Outcome
    {
        $repository = $this->bound($workdir);
        if ($repository === null) {
            return Outcome::failed(self::unready($workdir));
        }

        return $this->git->commitAndPush(
            $path,
            $this->branchOr($workdir),
            $this->token($repository->workspaceId(), $repository->secretId()),
            $repository->provider(),
            DeliveryPolicy::forWorkdir($workdir)->preserveCommit($this->branchOr($workdir)),
        );
    }

    #[Override]
    public function isPublished(Workdir $workdir, string $path): bool
    {
        $repository = $this->bound($workdir);
        if ($repository === null) {
            return false;
        }

        return $this->git->isPublished($path, $this->branchOr($workdir));
    }

    #[Override]
    public function discard(Workdir $workdir, string $path): Outcome
    {
        return $this->git->discard($path);
    }

    #[Override]
    public function resolve(Workdir $workdir, string $path, ResolutionStrategy $strategy): Outcome
    {
        $repository = $this->bound($workdir);
        if ($repository === null) {
            return Outcome::failed(self::unready($workdir));
        }

        return $this->git->reconcile(
            $path,
            $this->branchOr($workdir),
            $repository->baseBranch()->value(),
            $strategy,
            $this->token($repository->workspaceId(), $repository->secretId()),
            $repository->provider(),
        );
    }

    #[Override]
    public function sync(Workdir $workdir, string $path, BranchSyncStrategy $strategy): Outcome
    {
        $repository = $this->bound($workdir);
        if ($repository === null) {
            return Outcome::failed(self::unready($workdir));
        }

        return $this->git->syncWithBase(
            $path,
            $this->branchOr($workdir),
            $repository->baseBranch()->value(),
            $strategy,
            $this->token($repository->workspaceId(), $repository->secretId()),
            $repository->provider(),
        );
    }

    private function bound(Workdir $workdir): ?GitRepository
    {
        $repositoryId = $workdir->repositoryId();

        return $repositoryId === null
            ? null
            : $this->repositories->find($workdir->workspaceId(), $repositoryId);
    }

    private function unready(Workdir $workdir): string
    {
        return $workdir->repositoryId() === null
            ? 'the workdir has no repository'
            : 'the referenced repository no longer exists';
    }

    private function branchOr(Workdir $workdir): string
    {
        return $workdir->branch()?->value() ?? '';
    }

    private function token(WorkspaceId $workspaceId, ?WorkspaceSecretId $secretId): ?string
    {
        if ($secretId === null) {
            return null;
        }

        $secret = $this->secrets->find($workspaceId, $secretId);
        if ($secret === null) {
            return null;
        }

        return $this->cipher->decrypt($secret->ciphertext()->value());
    }
}
