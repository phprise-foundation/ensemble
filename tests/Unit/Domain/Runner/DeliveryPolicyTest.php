<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Runner;

use App\Domain\Kanban\Issue;
use App\Domain\Kanban\IssueId;
use App\Domain\Kanban\IssueKey;
use App\Domain\Kanban\IssueTypeId;
use App\Domain\Kanban\StatusId;
use App\Domain\Kanban\Workdir;
use App\Domain\Kanban\WorkdirId;
use App\Domain\Kanban\WorkdirKind;
use App\Domain\Runner\DeliveryPolicy;
use App\Domain\Tenancy\WorkspaceId;
use App\Domain\Vcs\GitRepositoryId;
use App\Domain\Vcs\PrivacyMode;
use PHPUnit\Framework\TestCase;

final class DeliveryPolicyTest extends TestCase
{
    public function testAnonymousPolicyProducesNeutralDeliveryTemplates(): void
    {
        [$issue, $workspaceId] = $this->issue();
        $workdir = new Workdir(
            WorkdirId::generate(),
            $workspaceId,
            $issue->id(),
            WorkdirKind::Repository,
            GitRepositoryId::generate(),
            'feat/ship-the-runner',
            privacyMode: PrivacyMode::Anonymous,
        );
        $policy = DeliveryPolicy::forWorkdir($workdir);
        $commit = $policy->deliveryCommit($issue, 'feat/ship-the-runner');

        self::assertSame('feat: Ship the runner', $commit->subject());
        self::assertSame('', $commit->body());
        self::assertSame('Automation', $commit->authorName());
        self::assertSame('automation@noreply.invalid', $commit->authorEmail());
        self::assertSame('feat: Ship the runner', $policy->pullRequestTitle($issue, $commit, 'feat/ship-the-runner'));
        self::assertSame('Ship the runner', $policy->pullRequestBody($issue, $commit));
        self::assertSame('feat: Ship the runner', $policy->mergeTitle($issue, 'Kaio', 'feat/ship-the-runner', 7));
        self::assertSame('Ship the runner', $policy->mergeBody($issue, 'Kaio', 'admin'));
        self::assertFalse($policy->commentsAllowed());
        $preserve = $policy->preserveCommit('feat/ship-the-runner');
        self::assertSame('feat: preserve work', $preserve->subject());
        self::assertSame('', $preserve->body());
        self::assertSame('Automation', $preserve->authorName());
        self::assertSame('automation@noreply.invalid', $preserve->authorEmail());
        $rendered = $commit->subject() . "\n" . $commit->body() . "\n" . $preserve->subject() . "\n" . $policy->pullRequestBody($issue, $commit) . "\n" . $policy->mergeBody($issue, 'Kaio', 'admin');
        foreach (['KAN-88', 'Kaio', 'Coder', 'Ensemble', 'Implemented by', 'Merged by', 'Issue:', '(#'] as $forbidden) {
            self::assertStringNotContainsString($forbidden, $rendered);
        }
    }

    public function testDefaultPolicyKeepsCurrentDeliveryTemplates(): void
    {
        [$issue] = $this->issue();
        $policy = DeliveryPolicy::default();
        $message = $policy->deliveryCommit($issue, 'feat/KAN-88-ship-the-runner');

        self::assertSame('feat(KAN-88): Ship the runner', $message->subject());
        self::assertSame('', $message->body());
        self::assertSame('Ensemble', $message->authorName());
        self::assertSame('ensemble@ensemble.local', $message->authorEmail());
        self::assertSame('wip: preserve work on feat/KAN-88-ship-the-runner', $policy->preserveCommit('feat/KAN-88-ship-the-runner')->subject());
        self::assertSame(
            "Internal issue description with agent and process details.\n\n",
            $policy->pullRequestBody($issue, $message),
        );
        self::assertSame('feat(Kaio/KAN-88): Ship the runner (#7)', $policy->mergeTitle($issue, 'Kaio', 'feat/KAN-88-ship-the-runner', 7));
        self::assertSame("Implemented by: Kaio\nMerged by: admin\nIssue: KAN-88", $policy->mergeBody($issue, 'Kaio', 'admin'));
        self::assertTrue($policy->commentsAllowed());
    }

    /** @return array{Issue, WorkspaceId} */
    private function issue(): array
    {
        $workspaceId = WorkspaceId::generate();
        $issue = new Issue(
            IssueId::generate(),
            new IssueKey('KAN-88'),
            $workspaceId,
            IssueTypeId::generate(),
            StatusId::generate(),
            'Ship the runner',
            'Internal issue description with agent and process details.',
            'admin',
        );

        return [$issue, $workspaceId];
    }
}
