<?php

declare(strict_types=1);

namespace App\Tests\Unit\Runner;

use App\Application\Runner\PromptComposer;
use App\Domain\Kanban\Issue;
use App\Domain\Kanban\IssueId;
use App\Domain\Kanban\IssueKey;
use App\Domain\Kanban\IssueTypeId;
use App\Domain\Kanban\Position;
use App\Domain\Kanban\Slug;
use App\Domain\Kanban\Status;
use App\Domain\Kanban\StatusId;
use App\Domain\Kanban\StatusType;
use App\Domain\Kanban\WorkflowId;
use App\Domain\Team\Agent;
use App\Domain\Team\AgentId;
use App\Domain\Team\Role;
use App\Domain\Team\RoleCapabilities;
use App\Domain\Team\RoleId;
use App\Domain\Team\RoleIds;
use App\Domain\Team\TeamId;
use App\Domain\Tenancy\WorkspaceId;
use PHPUnit\Framework\TestCase;

final class PromptComposerTest extends TestCase
{
    public function testTheImplementStageReadsThePlanAndAvoidsReReading(): void
    {
        $prompt = $this->compose();

        self::assertStringContainsString('.ens/plans/KAN-1.md', $prompt);
        self::assertStringContainsString('Do not re-read a file', $prompt);
        self::assertStringContainsString('Run the relevant tests', $prompt);
        self::assertStringContainsString('Keep the diff minimal', $prompt);
    }

    public function testTheImplementStageIncludesTheLatestFeedback(): void
    {
        $prompt = $this->compose('Kento Nanami: Blocking: fix the race in readIssue.');

        self::assertStringContainsString('## Recent feedback', $prompt);
        self::assertStringContainsString('Blocking: fix the race in readIssue.', $prompt);
    }

    public function testTheUnblockStageUsesTheBlockContextAndUnblockCommand(): void
    {
        $prompt = $this->compose('runner: Run safety quota reached.', true);

        self::assertStringContainsString('The issue is blocked.', $prompt);
        self::assertStringContainsString('## Unblock context', $prompt);
        self::assertStringContainsString('ens unblock --reason', $prompt);
        self::assertStringNotContainsString('Review the current branch/PR', $prompt);
    }

    private function compose(string $feedback = '', bool $unblocking = false): string
    {
        $workspaceId = new WorkspaceId(bin2hex(random_bytes(16)));
        $teamId = new TeamId(bin2hex(random_bytes(16)));
        $role = new Role(RoleId::generate(), $workspaceId, $teamId, 'Coder', '', false, false, implement: true);
        $agent = new Agent(AgentId::generate(), $workspaceId, $teamId, 'Ken Kaneki', 'A coder.');
        $agent->assignRoles(new RoleIds([$role->id()]));
        $status = new Status(
            StatusId::generate(),
            $workspaceId,
            WorkflowId::generate(),
            Slug::fromName('Coding'),
            'Coding',
            StatusType::Initial,
            '#4c9aff',
            new Position(1),
        );
        $issue = new Issue(
            IssueId::generate(),
            new IssueKey('KAN-1'),
            $workspaceId,
            IssueTypeId::generate(),
            $status->id(),
            'Colored issue id',
            'Every surface carries the type color.',
            'admin',
        );

        return (new PromptComposer())->compose(
            $workspaceId,
            $agent,
            $issue,
            $status,
            $role,
            RoleCapabilities::fromRoles([$role]),
            feedback: $feedback,
            unblocking: $unblocking,
        );
    }
}
