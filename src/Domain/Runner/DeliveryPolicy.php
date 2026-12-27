<?php

declare(strict_types=1);

namespace App\Domain\Runner;

use App\Domain\Kanban\Issue;
use App\Domain\Kanban\Status;
use App\Domain\Kanban\Workdir;
use App\Domain\Team\Agent;
use App\Domain\Team\Role;
use App\Domain\Vcs\PrivacyMode;

final readonly class DeliveryPolicy
{
    private const AUTHOR_NAME = 'Automation';
    private const AUTHOR_EMAIL = 'automation@noreply.invalid';

    private function __construct(private PrivacyMode $mode)
    {
    }

    public static function forWorkdir(Workdir $workdir): self
    {
        return new self($workdir->privacyMode() ?? PrivacyMode::Default);
    }

    public static function default(): self
    {
        return new self(PrivacyMode::Default);
    }

    public function commit(
        Issue $issue,
        Agent $agent,
        Role $role,
        Status $status,
        string $branch,
    ): CommitMessage {
        if (! $this->anonymous()) {
            return CommitMessage::forAgent($issue, $agent, $role, $status, $branch);
        }

        return $this->anonymousCommit($issue->summary(), $branch);
    }

    public function deliveryCommit(Issue $issue, string $branch): CommitMessage
    {
        if (! $this->anonymous()) {
            return CommitMessage::system(
                CommitMessage::typeForBranch($branch) . '(' . $issue->key()->value() . '): ' . $issue->summary(),
            );
        }

        return $this->anonymousCommit($issue->summary(), $branch);
    }

    public function preserveCommit(string $branch): CommitMessage
    {
        if (! $this->anonymous()) {
            return CommitMessage::system('wip: preserve work on ' . $branch);
        }

        return $this->anonymousCommit('preserve work', $branch);
    }

    public function pullRequestTitle(Issue $issue, CommitMessage $message, string $branch): string
    {
        if (! $this->anonymous()) {
            return $message->subject();
        }

        return $this->subject($issue->summary(), $branch);
    }

    public function pullRequestBody(Issue $issue, CommitMessage $message): string
    {
        if (! $this->anonymous()) {
            $body = trim($issue->description());

            return $body === '' ? $message->body() : $body . "\n\n" . $message->body();
        }

        return trim($issue->summary());
    }

    public function mergeTitle(Issue $issue, string $implementerName, string $branch, int $number): string
    {
        if (! $this->anonymous()) {
            return mb_substr(
                CommitMessage::typeForBranch($branch) . '(' . $implementerName . '/' . $issue->key()->value() . '): ' . $issue->summary() . ' (#' . $number . ')',
                0,
                240,
            );
        }

        return $this->subject($issue->summary(), $branch);
    }

    public function mergeBody(Issue $issue, string $implementerName, string $actorLogin): string
    {
        if (! $this->anonymous()) {
            return implode("\n", [
                'Implemented by: ' . $implementerName,
                'Merged by: ' . $actorLogin,
                'Issue: ' . $issue->key()->value(),
            ]);
        }

        return trim($issue->summary());
    }

    public function commentsAllowed(): bool
    {
        return ! $this->anonymous();
    }

    private function anonymous(): bool
    {
        return $this->mode === PrivacyMode::Anonymous;
    }

    private function anonymousCommit(string $summary, string $branch): CommitMessage
    {
        return new CommitMessage($this->subject($summary, $branch), '', self::AUTHOR_NAME, self::AUTHOR_EMAIL);
    }

    private function subject(string $summary, string $branch): string
    {
        return mb_substr(CommitMessage::typeForBranch($branch) . ': ' . $summary, 0, 120);
    }
}
