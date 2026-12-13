<?php

declare(strict_types=1);

namespace App\Infrastructure\Runner;

use App\Domain\Runner\BranchSyncStrategy;
use App\Domain\Runner\CommitMessage;
use App\Domain\Runner\Outcome;
use App\Domain\Runner\ResolutionStrategy;
use App\Domain\Vcs\ProbeResult;
use App\Domain\Vcs\Provider;
use App\Domain\Vcs\RepositoryProbe;
use Override;

final class GitClient implements RepositoryProbe
{
    private const DEFAULT_TIMEOUT_SECONDS = 900;

    public function __construct(
        private int $timeoutSeconds = self::DEFAULT_TIMEOUT_SECONDS,
    ) {
    }

    /** Ensures `$path` is a git working copy of `$branch` derived from `$base`. */
    public function ensureClone(
        string $url,
        string $base,
        string $branch,
        string $path,
        ?string $token = null,
        ?Provider $provider = null,
    ): Outcome {
        if (!is_dir($path . '/.git')) {
            $parent = dirname($path);
            if (!is_dir($parent)) {
                @mkdir($parent, 0775, true);
            }

            $clone = $this->git(
                is_dir($parent) ? $parent : (string) getenv('HOME'),
                $this->auth(['clone', '--no-checkout', '--branch', $base, $url, $path], $token, $provider),
            );
            if ($clone['exit'] !== 0) {
                return Outcome::failed('git clone failed: ' . $this->trailing($clone['output']));
            }
        }

        $fetch = $this->git($path, $this->auth(['fetch', 'origin'], $token, $provider));
        if ($fetch['exit'] !== 0) {
            return Outcome::failed('git fetch failed: ' . $this->trailing($fetch['output']));
        }

        $checkout = $this->git($path, $this->auth(['checkout', '-B', $branch, 'origin/' . $base], $token, $provider));
        if ($checkout['exit'] !== 0) {
            return Outcome::failed('git checkout failed: ' . $this->trailing($checkout['output']));
        }

        return Outcome::succeeded($branch);
    }

    /** Commits whatever the workdir changed and pushes the branch. */
    public function commitAndPush(
        string $path,
        string $branch,
        ?string $token = null,
        ?Provider $provider = null,
        ?CommitMessage $message = null,
    ): Outcome {
        $message ??= CommitMessage::system('run: apply agent work on ' . $branch);
        $committed = $this->commitAll($path, $message);
        if ($committed !== null) {
            return $committed;
        }

        return $this->push($path, $branch, false, $token, $provider);
    }

    public function isPublished(string $path, string $branch): bool
    {
        if (!is_dir($path . '/.git')) {
            return false;
        }
        $status = $this->git($path, ['status', '--porcelain']);
        if ($status['exit'] !== 0 || trim($status['output']) !== '') {
            return false;
        }
        $remote = $this->git($path, ['rev-parse', '--verify', 'origin/' . $branch]);
        if ($remote['exit'] !== 0) {
            return false;
        }
        $ahead = $this->git($path, ['rev-list', '--count', 'origin/' . $branch . '..HEAD']);

        return $ahead['exit'] === 0 && trim($ahead['output']) === '0';
    }

    public function discard(string $path): Outcome
    {
        $reset = $this->git($path, ['reset', '--hard', 'HEAD']);
        if ($reset['exit'] !== 0) {
            return Outcome::failed('git reset failed: ' . $this->trailing($reset['output']));
        }

        $clean = $this->git($path, ['clean', '-fd']);
        if ($clean['exit'] !== 0) {
            return Outcome::failed('git clean failed: ' . $this->trailing($clean['output']));
        }

        return Outcome::succeeded('local changes discarded');
    }

    #[Override]
    public function probe(string $url, Provider $provider, ?string $token): ProbeResult
    {
        $result = $this->git(
            sys_get_temp_dir(),
            $this->auth(['ls-remote', '--heads', $url], $token, $provider),
        );

        return $result['exit'] === 0
            ? ProbeResult::success()
            : ProbeResult::failure('could not reach the repository: ' . $this->trailing($result['output']));
    }

    /** Reconciles a conflicting workdir, leaving the workdir ready to run again. */
    public function reconcile(
        string $path,
        string $branch,
        string $base,
        ResolutionStrategy $strategy,
        ?string $token,
        ?Provider $provider = null,
    ): Outcome {
        $fetch = $this->git($path, $this->auth(['fetch', 'origin'], $token, $provider));
        if ($fetch['exit'] !== 0) {
            return Outcome::failed('git fetch failed: ' . $this->trailing($fetch['output']));
        }

        return match ($strategy) {
            ResolutionStrategy::RemoteWins => $this->remoteWins($path, $branch, $base, $token, $provider),
            ResolutionStrategy::LocalWins => $this->localWins($path, $branch, $token, $provider),
            ResolutionStrategy::Merge => $this->mergeAndPush($path, $branch, $base, $token, $provider),
        };
    }

    public function syncWithBase(
        string $path,
        string $branch,
        string $base,
        BranchSyncStrategy $strategy,
        ?string $token = null,
        ?Provider $provider = null,
    ): Outcome {
        $fetch = $this->git($path, $this->auth(['fetch', 'origin'], $token, $provider));
        if ($fetch['exit'] !== 0) {
            return Outcome::failed('git fetch failed: ' . $this->trailing($fetch['output']));
        }

        $checkout = $this->git($path, $this->auth(['checkout', $branch], $token, $provider));
        if ($checkout['exit'] !== 0) {
            return Outcome::failed('git checkout failed: ' . $this->trailing($checkout['output']));
        }

        $committed = $this->commitAll($path, CommitMessage::system('run: save local work before syncing ' . $base));
        if ($committed !== null) {
            return $committed;
        }

        $arguments = [
            '-c', 'user.name=Ensemble',
            '-c', 'user.email=ensemble@ensemble.local',
            'merge', '--no-edit',
        ];
        if ($strategy === BranchSyncStrategy::KeepWork) {
            $arguments[] = '-X';
            $arguments[] = 'ours';
        }
        if ($strategy === BranchSyncStrategy::KeepBase) {
            $arguments[] = '-X';
            $arguments[] = 'theirs';
        }
        $arguments[] = 'origin/' . $base;

        $merge = $this->git($path, $arguments);
        if ($merge['exit'] !== 0) {
            $this->git($path, ['merge', '--abort']);

            return Outcome::failed('git merge failed: ' . $this->trailing($merge['output']));
        }

        return $this->push($path, $branch, false, $token, $provider);
    }

    private function remoteWins(
        string $path,
        string $branch,
        string $base,
        ?string $token,
        ?Provider $provider,
    ): Outcome {
        $reset = $this->git($path, $this->auth(['checkout', '-B', $branch, 'origin/' . $base], $token, $provider));
        if ($reset['exit'] !== 0) {
            return Outcome::failed('git checkout failed: ' . $this->trailing($reset['output']));
        }

        return $this->push($path, $branch, true, $token, $provider);
    }

    private function localWins(string $path, string $branch, ?string $token, ?Provider $provider): Outcome
    {
        $committed = $this->commitAll($path, CommitMessage::system('run: keep the local work on ' . $branch));
        if ($committed !== null) {
            return $committed;
        }

        return $this->push($path, $branch, true, $token, $provider);
    }

    private function mergeAndPush(
        string $path,
        string $branch,
        string $base,
        ?string $token,
        ?Provider $provider,
    ): Outcome {
        $committed = $this->commitAll($path, CommitMessage::system('run: keep the local work on ' . $branch));
        if ($committed !== null) {
            return $committed;
        }

        $merge = $this->git($path, $this->auth(['merge', 'origin/' . $base], $token, $provider));
        if ($merge['exit'] !== 0) {
            return Outcome::failed('git merge failed: ' . $this->trailing($merge['output']));
        }

        return $this->push($path, $branch, false, $token, $provider);
    }

    private function commitAll(string $path, CommitMessage $message): ?Outcome
    {
        $add = $this->git($path, ['add', '-A']);
        if ($add['exit'] !== 0) {
            return Outcome::failed('git add failed: ' . $this->trailing($add['output']));
        }

        $status = $this->git($path, ['status', '--porcelain']);
        if ($status['output'] === '') {
            return null;
        }

        $arguments = [
            '-c', 'user.name=' . $message->authorName(),
            '-c', 'user.email=' . $message->authorEmail(),
            'commit',
            '-q',
            '-m', $message->subject(),
        ];
        if ($message->body() !== '') {
            $arguments[] = '-m';
            $arguments[] = $message->body();
        }
        $commit = $this->git($path, $arguments);
        if ($commit['exit'] !== 0) {
            return Outcome::failed('git commit failed: ' . $this->trailing($commit['output']));
        }

        return null;
    }

    private function push(
        string $path,
        string $branch,
        bool $force,
        ?string $token,
        ?Provider $provider,
    ): Outcome {
        $arguments = ['push', '-u', 'origin', $branch];
        if ($force) {
            array_unshift($arguments, '--force');
        }

        $push = $this->git($path, $this->auth($arguments, $token, $provider));
        if ($push['exit'] !== 0) {
            return Outcome::failed('git push failed: ' . $this->trailing($push['output']));
        }

        return Outcome::succeeded('pushed ' . $branch);
    }

    /**
     * @param list<string> $arguments
     * @return array{exit: int, output: string}
     */
    private function git(string $path, array $arguments): array
    {
        $pipe = proc_open(
            ['git', '-c', 'safe.directory=*', ...$arguments],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            $path,
            ['GIT_TERMINAL_PROMPT' => '0', 'HOME' => (string) getenv('HOME'), 'PATH' => (string) getenv('PATH')],
        );
        if ($pipe === false) {
            return ['exit' => 127, 'output' => 'proc_open failed'];
        }

        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        $output = ($stdout === false ? '' : $stdout) . ($stderr === false ? '' : $stderr);
        $deadline = time() + $this->timeoutSeconds;
        while (proc_get_status($pipe)['running'] ?? false) {
            if (time() > $deadline) {
                proc_terminate($pipe);
                $output .= "\ngit timed out";
                break;
            }
            usleep(1_000_000);
        }

        $exit = proc_get_status($pipe)['exitcode'] ?? 1;
        proc_close($pipe);

        return ['exit' => $exit, 'output' => $output];
    }

    /**
     * @param list<string> $arguments
     * @return list<string>
     */
    private function auth(array $arguments, ?string $token, ?Provider $provider = null): array
    {
        if ($token === null) {
            return $arguments;
        }

        $user = ($provider ?? Provider::GitHub)->gitTokenUser();
        $header = 'Authorization: Basic ' . base64_encode($user . ':' . $token);

        return ['-c', 'http.extraHeader=' . $header, ...$arguments];
    }

    private function trailing(string $output): string
    {
        return trim(mb_substr($output, -2000));
    }
}
