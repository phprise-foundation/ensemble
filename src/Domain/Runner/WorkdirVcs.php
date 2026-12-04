<?php

declare(strict_types=1);

namespace App\Domain\Runner;

use App\Domain\Kanban\Workdir;

/** Prepares (clone/fetch) and publishes (commit/push) a repository workdir. */
interface WorkdirVcs
{
    public function prepare(Workdir $workdir, string $path): Outcome;

    public function publish(Workdir $workdir, string $path, CommitMessage $message): Outcome;

    /** Commits and pushes whatever is left after a failed stage so no work is lost. */
    public function preserve(Workdir $workdir, string $path): Outcome;

    /** Discards local edits made by a stage that must not publish (PO, review, QA). */
    public function discard(Workdir $workdir, string $path): Outcome;

    /** Reconciles a conflicting workdir with the base branch and the agent branch. */
    public function resolve(Workdir $workdir, string $path, ResolutionStrategy $strategy): Outcome;

    /** Updates a published work branch with the repository base branch. */
    public function sync(Workdir $workdir, string $path, BranchSyncStrategy $strategy): Outcome;

    /** True when the working tree is clean and the branch is on the remote. */
    public function isPublished(Workdir $workdir, string $path): bool;
}
