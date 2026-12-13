<?php

declare(strict_types=1);

namespace App\Domain\Vcs;

final readonly class PullRequestState
{
    public function __construct(
        private string $url,
        private string $state,
        private bool $mergeable,
        private string $mergeStateStatus,
        private string $reason = '',
    ) {
    }

    public static function unknown(string $url, string $reason): self
    {
        return new self($url, 'unknown', false, 'UNKNOWN', $reason);
    }

    public function url(): string
    {
        return $this->url;
    }

    public function state(): string
    {
        return $this->state;
    }

    public function mergeable(): bool
    {
        return $this->mergeable;
    }

    public function mergeStateStatus(): string
    {
        return $this->mergeStateStatus;
    }

    public function conflicts(): bool
    {
        return $this->mergeStateStatus === 'DIRTY';
    }

    public function ready(): bool
    {
        return $this->state === 'open'
            && $this->mergeable
            && in_array($this->mergeStateStatus, ['CLEAN', 'HAS_HOOKS'], true);
    }

    public function reason(): string
    {
        if ($this->reason !== '') {
            return $this->reason;
        }
        if ($this->conflicts()) {
            return 'The pull request has conflicts with the base branch.';
        }
        if ($this->state === 'merged') {
            return 'The pull request is already merged.';
        }
        if ($this->state === 'closed') {
            return 'The pull request is closed.';
        }

        return match ($this->mergeStateStatus) {
            'BLOCKED' => 'The pull request is blocked by required checks or reviews.',
            'UNSTABLE' => 'The pull request has failing or pending checks.',
            'BEHIND' => 'The pull request is behind the base branch.',
            'DRAFT' => 'The pull request is still a draft.',
            'CLEAN', 'HAS_HOOKS' => 'The pull request is ready to merge.',
            default => 'The pull request state is not known yet.',
        };
    }
}
