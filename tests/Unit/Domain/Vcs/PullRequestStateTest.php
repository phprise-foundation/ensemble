<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Vcs;

use App\Domain\Vcs\PullRequestState;
use PHPUnit\Framework\TestCase;

final class PullRequestStateTest extends TestCase
{
    public function testCleanPullRequestIsReady(): void
    {
        $state = new PullRequestState('https://github.com/acme/app/pull/1', 'open', true, 'CLEAN');

        self::assertTrue($state->ready());
        self::assertFalse($state->conflicts());
        self::assertSame('The pull request is ready to merge.', $state->reason());
    }

    public function testDirtyPullRequestHasConflicts(): void
    {
        $state = new PullRequestState('https://github.com/acme/app/pull/2', 'open', false, 'DIRTY');

        self::assertTrue($state->conflicts());
        self::assertFalse($state->ready());
        self::assertSame('The pull request has conflicts with the base branch.', $state->reason());
    }

    public function testMergedPullRequestIsNotReady(): void
    {
        $state = new PullRequestState('https://github.com/acme/app/pull/4', 'merged', false, 'UNKNOWN');

        self::assertFalse($state->ready());
        self::assertSame('The pull request is already merged.', $state->reason());
    }

    public function testUnknownPullRequestIsNotReady(): void
    {
        $state = PullRequestState::unknown('https://github.com/acme/app/pull/3', 'GitHub unavailable.');

        self::assertFalse($state->ready());
        self::assertSame('GitHub unavailable.', $state->reason());
    }
}
