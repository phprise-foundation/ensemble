<?php

declare(strict_types=1);

namespace App\Tests\Integration\Runner;

use App\Application\Runner\AdvanceIssue;
use App\Application\Runner\ExecuteSweep;
use App\Application\Runner\ResolveWorkdirConflict;
use App\Application\Runner\PromptComposer;
use App\Application\Runner\ReadAgentOutcome;
use App\Application\Runner\ReportStage;
use App\Application\Runner\ResolveProfile;
use App\Domain\Contract\Runner\TextStyler;
use App\Domain\Runner\AgentExecutor;
use App\Domain\Runner\AgentRunContext;
use App\Domain\Runner\BranchSyncStrategy;
use App\Domain\Runner\CommitMessage;
use App\Domain\Kanban\FieldValues;
use App\Domain\Kanban\Issue;
use App\Domain\Kanban\IssueComment;
use App\Domain\Kanban\IssueCommentId;
use App\Domain\Kanban\IssueEventType;
use App\Domain\Kanban\IssueId;
use App\Domain\Kanban\IssueTypeRepository;
use App\Domain\Kanban\IssueType;
use App\Domain\Kanban\IssueTypeColor;
use App\Domain\Kanban\IssueTypeId;
use App\Domain\Kanban\IssueKey;
use App\Domain\Kanban\Level;
use App\Domain\Kanban\Position;
use App\Domain\Kanban\Slug;
use App\Domain\Kanban\Status;
use App\Domain\Kanban\StatusId;
use App\Domain\Kanban\StatusType;
use App\Domain\Kanban\Workflow;
use App\Domain\Kanban\WorkflowId;
use App\Domain\Kanban\Workdir;
use App\Domain\Kanban\WorkdirId;
use App\Domain\Kanban\WorkdirKind;
use App\Domain\Kanban\WorkdirState;
use App\Domain\Kanban\WorkdirStorage;
use App\Domain\Model\ModelId;
use App\Domain\Runner\ModelUsage;
use App\Domain\Runner\Outcome;
use App\Domain\Runner\Run;
use App\Domain\Runner\RunId;
use App\Domain\Runner\RunState;
use App\Domain\Runner\RunUsage;
use App\Domain\Runner\RunUsageId;
use App\Domain\Runner\UsagePlan;
use App\Domain\Runner\UsageReport;
use App\Domain\Runner\WorkdirPaths;
use App\Domain\Contract\Kanban\StorageUsage;
use App\Domain\Runner\AgentOutcome;
use App\Domain\Runner\WorkdirVcs;
use App\Application\Kanban\ArchiveDeliveredTree;
use App\Application\Kanban\CreateChildIssue;
use App\Application\Kanban\CreateIssue;
use App\Application\Kanban\MoveIssue;
use App\Application\Kanban\ValidateFieldValues;
use App\Application\Kanban\WipGuard;
use App\Domain\Exception\WipLimitException;
use App\Application\Kanban\ArchiveWorkdirs;
use App\Domain\Runner\ResolutionStrategy;
use App\Domain\Kanban\Transition;
use App\Domain\Kanban\TransitionId;
use App\Domain\Kanban\TransitionActor;
use App\Domain\Team\Agent;
use App\Domain\Team\AgentId;
use App\Domain\Team\LoopInterval;
use App\Domain\Team\Role;
use App\Domain\Team\RoleIds;
use App\Domain\Team\RoleId;
use App\Domain\Team\Team;
use App\Domain\Team\TeamId;
use App\Domain\Tenancy\Workspace;
use App\Domain\Tenancy\User;
use App\Domain\Tenancy\UserId;
use App\Domain\Tenancy\Login;
use App\Domain\Security\PasswordHash;
use App\Infrastructure\Persistence\Doctrine\Mapper\MembershipRecordMapper;
use App\Infrastructure\Persistence\Doctrine\Repository\DoctrineMembershipRepository;
use App\Application\Tenancy\WorkspaceGuard;
use App\Domain\Tenancy\PlanLimits;
use App\Domain\Tenancy\WorkspaceId;
use App\Domain\Tenancy\WorkspacePrefix;
use App\Domain\Vcs\GitRepository;
use App\Domain\Vcs\GitRepositoryId;
use App\Domain\Vcs\MergeResult;
use App\Domain\Vcs\PrivacyMode;
use App\Domain\Vcs\Provider;
use App\Domain\Vcs\PullRequestResult;
use App\Domain\Vcs\PullRequests;
use App\Domain\Vcs\PullRequestState;
use App\Infrastructure\Persistence\Doctrine\DoctrineEntityManagerFactory;
use App\Infrastructure\Persistence\Doctrine\DoctrineIssueKeyGenerator;
use App\Infrastructure\Persistence\Doctrine\Mapper\AgentRecordMapper;
use App\Infrastructure\Persistence\Doctrine\Mapper\FieldDefinitionRecordMapper;
use App\Infrastructure\Persistence\Doctrine\Mapper\GitRepositoryRecordMapper;
use App\Infrastructure\Persistence\Doctrine\Mapper\IssueRecordMapper;
use App\Infrastructure\Persistence\Doctrine\Mapper\IssueTypeRecordMapper;
use App\Infrastructure\Persistence\Doctrine\Mapper\IssueCommentRecordMapper;
use App\Infrastructure\Persistence\Doctrine\Mapper\IssueEventRecordMapper;
use App\Infrastructure\Persistence\Doctrine\Mapper\ProfileRecordMapper;
use App\Infrastructure\Persistence\Doctrine\Mapper\TransitionRecordMapper;
use App\Infrastructure\Persistence\Doctrine\Mapper\RoleRecordMapper;
use App\Infrastructure\Persistence\Doctrine\Mapper\RunRecordMapper;
use App\Infrastructure\Persistence\Doctrine\Mapper\RunUsageRecordMapper;
use App\Infrastructure\Persistence\Doctrine\Mapper\StatusRecordMapper;
use App\Infrastructure\Persistence\Doctrine\Mapper\TeamRecordMapper;
use App\Infrastructure\Persistence\Doctrine\Mapper\WorkdirRecordMapper;
use App\Infrastructure\Persistence\Doctrine\Mapper\WorkflowRecordMapper;
use App\Infrastructure\Persistence\Doctrine\Mapper\WorkspaceRecordMapper;
use App\Infrastructure\Persistence\Doctrine\Repository\DoctrineAgentRepository;
use App\Infrastructure\Persistence\Doctrine\Repository\DoctrineIssueCommentRepository;
use App\Infrastructure\Persistence\Doctrine\Repository\DoctrineIssueEventRepository;
use App\Infrastructure\Persistence\Doctrine\Repository\DoctrineFieldDefinitionRepository;
use App\Infrastructure\Persistence\Doctrine\Repository\DoctrineGitRepositories;
use App\Infrastructure\Persistence\Doctrine\Repository\DoctrineIssueRepository;
use App\Infrastructure\Persistence\Doctrine\Repository\DoctrineIssueTypeRepository;
use App\Infrastructure\Persistence\Doctrine\Repository\DoctrineProfileRepository;
use App\Infrastructure\Persistence\Doctrine\Repository\DoctrineRoleRepository;
use App\Infrastructure\Persistence\Doctrine\Repository\DoctrineRunRepository;
use App\Infrastructure\Persistence\Doctrine\Repository\DoctrineStageFailureRepository;
use App\Infrastructure\Model\YamlModelCatalog;
use App\Infrastructure\Persistence\Doctrine\Repository\DoctrineRunUsageRepository;
use App\Infrastructure\Runner\NullTextStyler;
use App\Infrastructure\Persistence\Doctrine\Repository\DoctrineStatusRepository;
use App\Infrastructure\Persistence\Doctrine\Repository\DoctrineTeamRepository;
use App\Infrastructure\Persistence\Doctrine\Repository\DoctrineTransitionRepository;
use App\Infrastructure\Persistence\Doctrine\Repository\DoctrineWorkflowRepository;
use App\Infrastructure\Persistence\Doctrine\Repository\DoctrineWorkdirRepository;
use App\Infrastructure\Persistence\Doctrine\Repository\DoctrineWorkspaceRepository;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use PHPUnit\Framework\TestCase;
use Throwable;

final class RunnerSweepTest extends TestCase
{
    private DoctrineIssueRepository $issues;
    private DoctrineWorkdirRepository $workdirs;
    private DoctrineGitRepositories $repositories;
    private DoctrineRunRepository $runs;
    private DoctrineAgentRepository $agents;
    private DoctrineStatusRepository $statuses;
    private DoctrineProfileRepository $profiles;
    private DoctrineWorkspaceRepository $workspaces;
    private DoctrineEntityManagerFactory $factory;
    private RecordedExecutor $executor;
    private RecordedVcs $vcs;
    private RecordedPullRequests $pullRequests;
    private DoctrineRoleRepository $roleRepository;
    private DoctrineIssueCommentRepository $comments;

    private TextStyler $styler;
    private string $teamId;
    private RoleId $coderRoleId;
    private WorkdirPathsForTest $paths;

    private StorageUsageForTest $storage;
    private WorkspaceId $workspaceId;
    private WorkdirId $workdirId;
    private EntityManagerInterface $entityManager;
    private StatusId $inboxId;
    private StatusId $refinedId;
    private StatusId $doneId;
    private StatusId $testingId;
    private WorkflowId $workflowId;
    private IssueTypeId $issueTypeId;
    private Issue $issue;
    private Agent $agent;
    private DoctrineWorkflowRepository $workflows;
    private DoctrineIssueTypeRepository $issueTypes;

    protected function setUp(): void
    {
        try {
            $this->entityManager = DoctrineEntityManagerFactory::fromEnvironment(true)->recreateSchema();
        } catch (Throwable $error) {
            self::markTestSkipped('PostgreSQL test database unavailable: ' . $error->getMessage());
        }

        $this->factory = DoctrineEntityManagerFactory::fromEnvironment(true);
        $this->paths = new WorkdirPathsForTest();
        $this->storage = new StorageUsageForTest();
        $this->vcs = new RecordedVcs();
        $this->pullRequests = new RecordedPullRequests();
        $this->executor = new RecordedExecutor();
        $this->workspaceId = new WorkspaceId(bin2hex(random_bytes(16)));

        $workflowRepository = new DoctrineWorkflowRepository($this->entityManager, new WorkflowRecordMapper());
        $this->workflows = $workflowRepository;
        $issueTypes = new DoctrineIssueTypeRepository($this->entityManager, new IssueTypeRecordMapper());
        $this->issueTypes = $issueTypes;
        $teams = new DoctrineTeamRepository($this->entityManager, new TeamRecordMapper());
        $this->statuses = new DoctrineStatusRepository($this->entityManager, new StatusRecordMapper());
        $this->workdirs = new DoctrineWorkdirRepository($this->entityManager, new WorkdirRecordMapper());
        $this->repositories = new DoctrineGitRepositories($this->entityManager, new GitRepositoryRecordMapper());
        $this->issues = new DoctrineIssueRepository($this->entityManager, new IssueRecordMapper());
        $this->runs = new DoctrineRunRepository($this->entityManager, new RunRecordMapper());
        $this->agents = new DoctrineAgentRepository($this->entityManager, new AgentRecordMapper());
        $this->profiles = new DoctrineProfileRepository($this->entityManager, new ProfileRecordMapper());
        $this->workspaces = new DoctrineWorkspaceRepository($this->entityManager, new WorkspaceRecordMapper());
        $this->roleRepository = new DoctrineRoleRepository($this->entityManager, new RoleRecordMapper());
        $this->comments = new DoctrineIssueCommentRepository($this->entityManager, new IssueCommentRecordMapper());
        $this->styler = new NullTextStyler();

        $this->workspaces->add(new Workspace($this->workspaceId, 'Dev', new WorkspacePrefix('KAN')));
        $workflow = new Workflow(WorkflowId::generate(), $this->workspaceId, Slug::fromName('Delivery'), 'Delivery');
        $workflowRepository->add($workflow);
        $issueType = new IssueType(
            IssueTypeId::generate(),
            $this->workspaceId,
            $workflow->id(),
            Slug::fromName('Task'),
            'Task',
            new Level(1),
            new IssueTypeColor('#57d9a3'),
        );
        $issueTypes->add($issueType);
        $this->workflowId = $workflow->id();
        $this->issueTypeId = $issueType->id();
        $team = new Team(TeamId::generate(), $this->workspaceId, 'Squad');
        $teams->add($team);
        $this->teamId = $team->id()->value();
        $role = new Role(RoleId::generate(), $this->workspaceId, $team->id(), 'Coder', implement: true);
        $this->roleRepository->add($role);
        $this->coderRoleId = $role->id();
        $status = new Status(
            StatusId::generate(),
            $this->workspaceId,
            $workflow->id(),
            Slug::fromName('Inbox'),
            'Inbox',
            StatusType::Initial,
            '#4c9aff',
            new Position(10),
            null,
            null,
            new RoleIds([$role->id()]),
        );
        $this->statuses->add($status);
        $this->inboxId = $status->id();
        $refined = new Status(
            StatusId::generate(),
            $this->workspaceId,
            $workflow->id(),
            Slug::fromName('Refined'),
            'Refined',
            StatusType::Transitional,
            '#36b37e',
            new Position(20),
        );
        $this->statuses->add($refined);
        $this->refinedId = $refined->id();
        $done = new Status(
            StatusId::generate(),
            $this->workspaceId,
            $workflow->id(),
            Slug::fromName('Done'),
            'Done',
            StatusType::Final,
            '#6b778c',
            new Position(30),
        );
        $this->statuses->add($done);
        $this->doneId = $done->id();
        $testing = new Status(
            StatusId::generate(),
            $this->workspaceId,
            $workflow->id(),
            Slug::fromName('Testing'),
            'Testing',
            StatusType::Transitional,
            '#ffab00',
            new Position(40),
        );
        $this->statuses->add($testing);
        $this->testingId = $testing->id();

        $this->issue = new Issue(
            IssueId::generate(),
            new IssueKey('KAN-1'),
            $this->workspaceId,
            $issueType->id(),
            $status->id(),
            'Ship the runner',
            'Make the runner execute work.',
            'admin',
            null,
            new FieldValues(),
        );
        $workdir = new Workdir(WorkdirId::generate(), $this->workspaceId, $this->issue->id(), WorkdirKind::Scratch);
        $this->issue->assignWorkdir($workdir->id());
        $this->issues->add($this->issue);
        $this->entityManager->getConnection()->executeStatement(
            'INSERT INTO issue_sequences (workspace_id, next_number) VALUES (?, 2)',
            [$this->workspaceId->value()],
        );
        $this->workdirs->add($workdir);
        $this->workdirId = $workdir->id();

        $this->agent = new Agent(AgentId::generate(), $this->workspaceId, $team->id(), 'Kaio', 'A pragmatic builder.');
        $this->agent->assignRoles(new RoleIds([$role->id()]));
        $this->agents->add($this->agent);
    }

    public function testWorkflowWipBlocksASecondIssueFromEnteringATransitionalStatus(): void
    {
        $this->limitWorkflowWip(1);
        $this->moveIssueTo($this->testingId);
        $second = $this->issueInInbox('KAN-2');
        $target = $this->statuses->find($this->workspaceId, $this->testingId) ?? self::fail('status vanished');

        $this->expectException(WipLimitException::class);
        $this->wip()->assertCanEnter($second, $target);
    }

    public function testAnIssueAlreadyInATransitionalStatusIgnoresTheWorkflowWip(): void
    {
        $this->limitWorkflowWip(1);
        $this->moveIssueTo($this->testingId);
        $target = $this->statuses->find($this->workspaceId, $this->refinedId) ?? self::fail('status vanished');

        $this->wip()->assertCanEnter($this->issue, $target);
        self::assertTrue(true);
    }

    public function testAStatusWipLimitBlocksEntry(): void
    {
        $testing = $this->statuses->find($this->workspaceId, $this->testingId) ?? self::fail('status vanished');
        $testing->changeWipLimit(1);
        $this->statuses->update($testing);
        $this->moveIssueTo($this->testingId);
        $second = $this->issueInInbox('KAN-4');

        $this->expectException(WipLimitException::class);
        $this->wip()->assertCanEnter($second, $testing);
    }

    public function testTheRunnerRetriesABlockedTransitionWithoutRunningAnAgent(): void
    {
        $this->limitWorkflowWip(1);
        $this->moveIssueTo($this->testingId);
        $second = $this->issueInInbox('KAN-3');
        $this->seedTransition($this->inboxId, $this->testingId, TransitionActor::Agent);
        $advance = $this->advance();
        $advance->afterRun($this->agent, $second, AgentOutcome::none());

        $blocked = $this->issues->find($this->workspaceId, $second->key()) ?? self::fail('issue vanished');
        self::assertSame($this->testingId->value(), $blocked->pendingStatusId()?->value());
        self::assertSame($this->inboxId->value(), $blocked->statusId()->value());

        $this->issue->moveTo($this->doneId, new DateTimeImmutable());
        $this->issues->update($this->issue);
        $advance->retry($blocked);

        $moved = $this->issues->find($this->workspaceId, $second->key()) ?? self::fail('issue vanished');
        self::assertSame($this->testingId->value(), $moved->statusId()->value());
        self::assertNull($moved->pendingStatusId());
        self::assertSame([], $this->executor->executions);
    }

    public function testTheSweepDoesNotStartANewIssueWhileTheWorkflowWipIsFull(): void
    {
        $this->limitWorkflowWip(1);
        $this->moveIssueTo($this->testingId);
        $this->issueInInbox('KAN-5');
        $this->attachPending();
        $this->sweep();

        self::assertSame([], $this->executor->executions);
    }

    public function testWipLimitIsScopedByParentFamily(): void
    {
        $this->limitWorkflowWip(1);
        $this->moveIssueTo($this->testingId);
        $other = $this->issueInInbox('KAN-6', 'KAN-99');
        $this->attachPending();
        $this->sweep();

        self::assertCount(1, $this->executor->executions);
        self::assertCount(1, $this->runs->forIssue($this->workspaceId, $other->id()));
    }

    public function testCompletesAnIssueWithoutAWorkflowUserTransition(): void
    {
        $move = new MoveIssue(
            $this->issues,
            $this->issueTypes,
            $this->statuses,
            new DoctrineTransitionRepository($this->entityManager, new TransitionRecordMapper()),
            new DoctrineIssueEventRepository($this->entityManager, new IssueEventRecordMapper()),
            new WorkspaceGuard(
                $this->workspaces,
                new DoctrineMembershipRepository($this->entityManager, new MembershipRecordMapper()),
            ),
            $this->wip(),
            new ArchiveDeliveredTree($this->issues, $this->statuses),
        );

        $done = $move->complete($this->admin(), $this->workspaceId, $this->issue->key(), $this->doneId);

        self::assertSame($this->doneId->value(), $done->statusId()->value());
        self::assertFalse($done->readyToMerge());
    }

    public function testSweepsTheStatusClosestToTheEndFirst(): void
    {
        $late = new Status(
            StatusId::generate(),
            $this->workspaceId,
            $this->workflowId,
            Slug::fromName('Late'),
            'Late',
            StatusType::Transitional,
            '#ff0000',
            new Position(50),
            null,
            null,
            new RoleIds([$this->coderRoleId]),
        );
        $this->statuses->add($late);
        $lateIssue = new Issue(
            IssueId::generate(),
            new IssueKey('KAN-2'),
            $this->workspaceId,
            $this->issueTypeId,
            $late->id(),
            'Late priority',
            'Deliver first.',
            'admin',
            null,
            new FieldValues(),
            workdirId: $this->workdirId,
            rank: 1,
        );
        $this->issues->add($lateIssue);
        $this->attachPending();
        $this->sweep();

        self::assertCount(2, $this->executor->prompts);
        self::assertStringContainsString('Late priority', $this->executor->prompts[0]);
        self::assertStringContainsString('Ship the runner', $this->executor->prompts[1]);
    }

    public function testSweepVisiblySkipsWhenUnboundAndRunsWhenBound(): void
    {
        $this->sweep();
        $runs = $this->runs->forIssue($this->workspaceId, $this->issue->id());
        self::assertCount(1, $runs);
        self::assertSame('skipped', $runs[0]->state()->value);
        self::assertSame('the issue workdir is not bound yet (scratch)', $runs[0]->reason());
        self::assertSame([], $this->executor->executions);

        $this->sweep();
        self::assertCount(1, $this->runs->forIssue($this->workspaceId, $this->issue->id()));

        $this->bindWorkdir();
        $this->sweep();
        $runs = $this->runs->forIssue($this->workspaceId, $this->issue->id());
        self::assertCount(2, $runs);
        $executed = $runs[1];
        self::assertSame('succeeded', $executed->state()->value);
        self::assertNotNull($executed->prompt());
        self::assertStringContainsString('Ship the runner', (string) $executed->prompt());
        self::assertSame($this->paths->path($this->workspaceId, $this->workdirId), $this->executor->executions[0]);
    }

    public function testExpiredLeasesReclaimOncePerSweep(): void
    {
        $run = new Run(
            RunId::generate(),
            $this->workspaceId,
            $this->agent->id(),
            $this->issue->id(),
            RunState::Claimed,
            null,
            2,
            new DateTimeImmutable('-10 seconds'),
        );
        $this->runs->add($run);
        $this->attachPending();

        $this->sweep();

        $runs = $this->runs->forIssue($this->workspaceId, $this->issue->id());
        self::assertCount(1, $runs);
        self::assertSame('failed', $runs[0]->state()->value);
        self::assertSame('the run lost its lease', $runs[0]->reason());
        $issue = $this->issues->find($this->workspaceId, $this->issue->key()) ?? self::fail('issue vanished');
        self::assertTrue($issue->blocked());
        self::assertStringContainsString('timeout', (string) $issue->blockedReason());
    }

    public function testRecordsUsageInTheLedger(): void
    {
        $this->executor->usage = new UsageReport([
            new ModelUsage('free-deepseek', UsagePlan::Free, 1, 1_000_000, 0, 0, 0, 0, 0),
            new ModelUsage('glm-5.3-flash', UsagePlan::Paid, 1, 0, 1_000_000, 500_000, 0, 0, 1_500_000),
        ]);
        $this->attachPending();
        $this->sweep();

        $rows = $this->entityManager->getConnection()->fetchAllAssociative(
            'SELECT model_id, plan, provider_model, input_tokens, output_tokens, reasoning_tokens,
                    actual_cost_micros, charged_cost_micros
             FROM run_usage
             ORDER BY provider_model',
        );
        self::assertCount(2, $rows);
        self::assertSame('ens26.1-flash', $rows[0]['model_id']);
        self::assertSame('free', $rows[0]['plan']);
        self::assertSame('free-deepseek', $rows[0]['provider_model']);
        self::assertSame(1_000_000, $rows[0]['input_tokens']);
        self::assertSame(310_000, $rows[0]['charged_cost_micros']);
        self::assertSame('paid', $rows[1]['plan']);
        self::assertSame(1_500_000, $rows[1]['output_tokens'] + $rows[1]['reasoning_tokens']);
        self::assertSame(1_800_000, $rows[1]['charged_cost_micros']);
    }

    public function testSkipsWhenTheDailyBudgetIsReached(): void
    {
        $this->agent->changeLimits(1_000_000, 0, 0);
        $this->agents->update($this->agent);
        $this->recordUsage(1_000_000);
        $this->attachPending();
        $this->sweep();

        $runs = $this->runs->forIssue($this->workspaceId, $this->issue->id());
        self::assertSame('skipped', $runs[0]->state()->value);
        self::assertSame('daily budget reached ($1.000000 of $1.000000)', $runs[0]->reason());
        self::assertSame([], $this->executor->executions);
    }

    public function testRunsWithoutAnAgentDailyBudget(): void
    {
        $this->recordUsage(2_000_000);
        $this->attachPending();
        $this->sweep();

        $runs = $this->runs->forIssue($this->workspaceId, $this->issue->id());
        self::assertSame('succeeded', $runs[0]->state()->value);
        self::assertCount(1, $this->executor->executions);
    }

    public function testSkipsTheAgentWhoseSafetyQuotaForTheStatusIsSpent(): void
    {
        $this->failRunWithActualCost($this->inboxId, 300_000);
        $this->attachPending();
        $this->sweep();

        self::assertSame([], $this->executor->executions);
        $issue = $this->issues->find($this->workspaceId, $this->issue->key()) ?? self::fail('the issue vanished');
        self::assertFalse($issue->blocked());

        $second = $this->addCoderAgent('Second Coder');
        $this->sweep();
        self::assertCount(1, $this->executor->executions);
        self::assertSame($second->id()->value(), $this->executor->agents[0]->id()->value());
    }

    public function testTheSafetyQuotaIsPerStatus(): void
    {
        $this->failRunWithActualCost($this->testingId, 300_000);
        $this->attachPending();
        $this->sweep();

        self::assertCount(1, $this->executor->contexts);
        self::assertSame(300_000, $this->executor->contexts[0]->remainingBudgetMicros());
        $issue = $this->issues->find($this->workspaceId, $this->issue->key()) ?? self::fail('the issue vanished');
        self::assertFalse($issue->blocked());
    }

    public function testTheRunBudgetIsTheRemainingQuota(): void
    {
        $this->failRunWithActualCost($this->inboxId, 100_000);
        $this->attachPending();
        $this->sweep();

        self::assertCount(1, $this->executor->contexts);
        self::assertSame(200_000, $this->executor->contexts[0]->remainingBudgetMicros());
    }

    public function testBudgetExitBlocksAndNextAttemptEscalatesModelAfterUnblock(): void
    {
        $this->addUnblocker('Lead');
        $this->agent->configure('ens26.1-lite', '', new LoopInterval(300));
        $this->agents->update($this->agent);
        $this->executor->budgetReached = true;
        $this->executor->usage = new UsageReport([
            new ModelUsage('glm-5.3-flash', UsagePlan::Paid, 1, 0, 0, 0, 0, 0, 300_000),
        ]);
        $this->attachPending();
        $this->sweep();

        $issue = $this->issues->find($this->workspaceId, $this->issue->key()) ?? self::fail('the issue vanished');
        self::assertTrue($issue->blocked());
        self::assertSame('ens26.1-lite', $this->executor->contexts[0]->modelId());
        self::assertStringContainsString('budget', (string) $issue->blockedReason());

        $this->executor->budgetReached = false;
        $this->executor->outcome = ['outcome' => 'unblocked', 'reason' => 'Retry with the next model.'];
        $this->sweep();
        $issue = $this->issues->find($this->workspaceId, $this->issue->key()) ?? self::fail('the issue vanished');
        self::assertFalse($issue->blocked());

        $this->executor->outcome = null;
        $this->executor->budgetReached = true;
        $this->sweep();
        $issue = $this->issues->find($this->workspaceId, $this->issue->key()) ?? self::fail('the issue vanished');
        self::assertTrue($issue->blocked());
        $stage = array_values(array_filter($this->executor->contexts, static fn(AgentRunContext $context): bool => ! in_array('unblocked', $context->allowedOutcomes(), true)));
        self::assertSame('ens26.1-flash', $stage[1]->modelId());
        $comments = $this->comments->forIssue($this->workspaceId, $issue->id());
        self::assertStringContainsString('Run failed: execution', $comments[0]->body());
    }

    public function testAnUnblockedRunCanCompleteOnTheEscalatedModel(): void
    {
        $this->addUnblocker('Lead');
        $this->agent->configure('ens26.1-lite', '', new LoopInterval(300));
        $this->agents->update($this->agent);
        $this->executor->budgetReached = true;
        $this->attachPending();
        $this->sweep();
        $this->executor->budgetReached = false;
        $this->executor->outcome = ['outcome' => 'unblocked', 'reason' => 'Retry with the next model.'];
        $this->sweep();
        $this->executor->outcome = null;
        $this->sweep();

        $issue = $this->issues->find($this->workspaceId, $this->issue->key()) ?? self::fail('the issue vanished');
        self::assertFalse($issue->blocked());
        $stage = array_values(array_filter($this->executor->contexts, static fn(AgentRunContext $context): bool => ! in_array('unblocked', $context->allowedOutcomes(), true)));
        self::assertSame('ens26.1-flash', $stage[1]->modelId());
        self::assertSame('succeeded', $this->runs->forIssue($this->workspaceId, $issue->id())[2]->state()->value);
    }

    public function testThirdExecutionFailureLocksTheAgentForTheDay(): void
    {
        $lead = $this->addUnblocker('Lead');
        $this->agent->configure('ens26.1-lite', '', new LoopInterval(300));
        $this->agents->update($this->agent);
        $this->executor->budgetReached = true;
        $this->attachPending();

        for ($attempt = 0; $attempt < 3; $attempt++) {
            $this->executor->budgetReached = true;
            $this->executor->outcome = null;
            $this->sweep();
            $issue = $this->issues->find($this->workspaceId, $this->issue->key()) ?? self::fail('the issue vanished');
            self::assertTrue($issue->blocked());
            $this->executor->budgetReached = false;
            $this->executor->outcome = ['outcome' => 'unblocked', 'reason' => 'Try again with the escalated model.'];
            $this->sweep();
        }

        $issue = $this->issues->find($this->workspaceId, $this->issue->key()) ?? self::fail('the issue vanished');
        self::assertFalse($issue->blocked());
        self::assertSame(['ens26.1-lite', 'ens26.1-flash', 'ens26.1-plus'], array_map(
            static fn(AgentRunContext $context): string => $context->modelId(),
            array_values(array_filter($this->executor->contexts, static fn(AgentRunContext $context): bool => ! in_array('unblocked', $context->allowedOutcomes(), true))),
        ));

        $this->executor->budgetReached = false;
        $this->executor->outcome = null;
        $this->sweep();
        self::assertCount(6, $this->executor->executions);

        $second = $this->addCoderAgent('Second Coder');
        $second->configure('ens26.1-lite', '', new LoopInterval(300));
        $this->agents->update($second);
        $this->sweep();
        $issue = $this->issues->find($this->workspaceId, $this->issue->key()) ?? self::fail('the issue vanished');
        self::assertCount(7, $this->executor->executions);
        self::assertSame($second->id()->value(), $this->executor->agents[6]->id()->value());
        self::assertSame('ens26.1-lite', $this->executor->contexts[6]->modelId());
        self::assertSame($lead->id()->value(), $lead->id()->value());
    }

    public function testUnblockerWithStageRoleResumesWorkAfterUnblocking(): void
    {
        $lead = $this->addUnblocker('Lead', true);
        $this->agent->configure('ens26.1-lite', '', new LoopInterval(300));
        $this->agents->update($this->agent);
        $this->executor->budgetReached = true;
        $this->attachPending();
        $this->sweep();

        $issue = $this->issues->find($this->workspaceId, $this->issue->key()) ?? self::fail('the issue vanished');
        self::assertTrue($issue->blocked());

        $this->executor->budgetReached = false;
        $this->executor->outcome = ['outcome' => 'unblocked', 'reason' => 'Resume the work.'];
        $this->sweep();
        self::assertCount(2, $this->executor->executions);

        $this->executor->outcome = null;
        $this->sweep();
        $issue = $this->issues->find($this->workspaceId, $this->issue->key()) ?? self::fail('the issue vanished');
        self::assertCount(3, $this->executor->executions);
        self::assertSame($this->agent->id()->value(), $this->executor->agents[2]->id()->value());
        self::assertSame('ens26.1-flash', $this->executor->contexts[2]->modelId());
        $resumed = array_values(array_filter(
            $this->runs->forIssue($this->workspaceId, $issue->id()),
            fn($run): bool => $run->agentId()->value() === $this->agent->id()->value() && ! $run->unblocking(),
        ));
        self::assertCount(2, $resumed);
        self::assertSame('succeeded', $resumed[count($resumed) - 1]->state()->value);
        self::assertSame($lead->id()->value(), $lead->id()->value());
    }

    public function testExecutionFailureCountResetsOnTheNextDay(): void
    {
        $lead = $this->addUnblocker('Lead');
        $this->agent->configure('ens26.1-lite', '', new LoopInterval(300));
        $this->agents->update($this->agent);
        $this->executor->budgetReached = true;
        $this->attachPending();
        for ($attempt = 0; $attempt < 3; $attempt++) {
            $this->executor->budgetReached = true;
            $this->executor->outcome = null;
            $this->sweep();
            $this->executor->budgetReached = false;
            $this->executor->outcome = ['outcome' => 'unblocked', 'reason' => 'Try again.'];
            $this->sweep();
        }
        $this->entityManager->getConnection()->executeStatement(
            "UPDATE stage_failures SET failure_day = '2000-01-01'",
        );
        $this->executor->budgetReached = false;
        $this->executor->outcome = null;
        $this->sweep();

        self::assertCount(7, $this->executor->executions);
        self::assertSame('ens26.1-lite', $this->executor->contexts[6]->modelId());
        self::assertSame($this->agent->id()->value(), $this->executor->agents[6]->id()->value());
        self::assertSame($lead->id()->value(), $lead->id()->value());
    }

    public function testABalanceLimitedBudgetExitDoesNotBlockAsQuota(): void
    {
        $workspace = $this->workspaces->find($this->workspaceId) ?? self::fail('workspace vanished');
        $workspace->changeCredit(10_000);
        $this->workspaces->update($workspace);
        $this->executor->budgetReached = true;
        $this->executor->usage = new UsageReport([
            new ModelUsage('glm-5.3-flash', UsagePlan::Paid, 1, 0, 0, 0, 0, 0, 3_000),
        ]);
        $this->attachPending();
        $this->sweep();

        self::assertCount(1, $this->executor->contexts);
        self::assertSame(3_000, $this->executor->contexts[0]->remainingBudgetMicros());
        $issue = $this->issues->find($this->workspaceId, $this->issue->key()) ?? self::fail('the issue vanished');
        self::assertTrue($issue->blocked());
        self::assertStringContainsString('budget', (string) $issue->blockedReason());
    }

    public function testASuccessfulRunDoesNotBlockWhenItConsumesTheQuota(): void
    {
        $this->executor->usage = new UsageReport([
            new ModelUsage('glm-5.3-flash', UsagePlan::Paid, 1, 0, 0, 0, 0, 0, 300_000),
        ]);
        $this->attachPending();
        $this->sweep();

        $issue = $this->issues->find($this->workspaceId, $this->issue->key()) ?? self::fail('the issue vanished');
        self::assertFalse($issue->blocked());
    }

    public function testKeepsTheModelTokenRateWhenTheAgentHasNoLimit(): void
    {
        $this->recordUsage(0, 1, 4_000_000);
        $this->attachPending();
        $this->sweep();

        $runs = $this->runs->forIssue($this->workspaceId, $this->issue->id());
        self::assertSame('skipped', $runs[0]->state()->value);
        self::assertSame('token rate reached (4000000 tokens in the last minute, limit 4000000)', $runs[0]->reason());
        self::assertSame([], $this->executor->executions);
    }

    public function testTheDailyBudgetResetsEveryDay(): void
    {
        $this->agent->changeLimits(1_000_000, 0, 0);
        $this->agents->update($this->agent);
        $this->recordUsage(1_000_000, 1, 0, new DateTimeImmutable('-1 day'));
        $this->attachPending();
        $this->sweep();

        self::assertCount(1, $this->executor->executions);
        self::assertSame(300_000, $this->executor->contexts[0]->remainingBudgetMicros());
    }

    public function testSkipsWhenTheWorkspaceBalanceIsExhausted(): void
    {
        $workspace = $this->workspaces->find($this->workspaceId) ?? self::fail('workspace vanished');
        $workspace->changeCredit(1_000);
        $this->workspaces->update($workspace);
        $this->recordUsage(1_000);
        $this->attachPending();
        $this->sweep();

        self::assertSame([], $this->executor->executions);
    }

    public function testDoesNotStartARunWhenTheCostBudgetRoundsToZero(): void
    {
        $workspace = $this->workspaces->find($this->workspaceId) ?? self::fail('workspace vanished');
        $workspace->changeCredit(1_000);
        $this->workspaces->update($workspace);
        $this->recordUsage(999_999);
        $this->attachPending();
        $this->sweep();

        self::assertSame([], $this->executor->executions);
        self::assertCount(0, $this->runs->forIssue($this->workspaceId, $this->issue->id()));
    }

    public function testPassesTheRemainingBudgetToTheExecutor(): void
    {
        $this->agent->changeLimits(1_000_000, 0, 0);
        $this->agents->update($this->agent);
        $this->recordUsage(250_000);
        $this->attachPending();
        $this->sweep();

        self::assertCount(1, $this->executor->contexts);
        self::assertSame(225_000, $this->executor->contexts[0]->remainingBudgetMicros());
    }

    public function testConvertsTheWorkspaceCreditToACostBudget(): void
    {
        $workspace = $this->workspaces->find($this->workspaceId) ?? self::fail('workspace vanished');
        $workspace->changeCredit(1_000_000);
        $this->workspaces->update($workspace);
        $this->recordUsage(900_000);
        $this->attachPending();
        $this->sweep();

        self::assertCount(1, $this->executor->contexts);
        self::assertSame(30_000, $this->executor->contexts[0]->remainingBudgetMicros());
    }

    public function testReservesTheRunBudgetInTheRun(): void
    {
        $workspace = $this->workspaces->find($this->workspaceId) ?? self::fail('workspace vanished');
        $workspace->changeCredit(1_000_000);
        $this->workspaces->update($workspace);
        $this->attachPending();
        $this->sweep();

        $runs = $this->runs->forIssue($this->workspaceId, $this->issue->id());
        self::assertCount(1, $runs);
        self::assertSame(166_667, $runs[0]->budgetMicros());
        self::assertSame(300_000, $this->executor->contexts[0]->remainingBudgetMicros());
    }

    public function testAnActiveReservationReducesTheAvailableBalance(): void
    {
        $workspace = $this->workspaces->find($this->workspaceId) ?? self::fail('workspace vanished');
        $workspace->changeCredit(1_000_000);
        $this->workspaces->update($workspace);
        $reserved = new Run(
            RunId::generate(),
            $this->workspaceId,
            AgentId::generate(),
            new IssueId(str_repeat('a', 32)),
            RunState::Running,
            leaseExpiresAt: new DateTimeImmutable('+1 hour'),
            startedAt: new DateTimeImmutable(),
        );
        $reserved->reserve(950_000);
        $this->runs->add($reserved);
        $this->attachPending();
        $this->sweep();

        self::assertCount(1, $this->executor->contexts);
        self::assertSame(15_000, $this->executor->contexts[0]->remainingBudgetMicros());
    }

    public function testSkipsWhenActiveReservationsConsumeTheBalance(): void
    {
        $workspace = $this->workspaces->find($this->workspaceId) ?? self::fail('workspace vanished');
        $workspace->changeCredit(1_000_000);
        $this->workspaces->update($workspace);
        $reserved = new Run(
            RunId::generate(),
            $this->workspaceId,
            AgentId::generate(),
            new IssueId(str_repeat('b', 32)),
            RunState::Running,
            leaseExpiresAt: new DateTimeImmutable('+1 hour'),
            startedAt: new DateTimeImmutable(),
        );
        $reserved->reserve(1_000_000);
        $this->runs->add($reserved);
        $this->attachPending();
        $this->sweep();

        self::assertSame([], $this->executor->executions);
    }

    public function testSkipsWhenTheRequestRateIsReached(): void
    {
        $this->agent->changeLimits(0, 5, 0);
        $this->agents->update($this->agent);
        $this->recordUsage(0, 5);
        $this->attachPending();
        $this->sweep();

        $runs = $this->runs->forIssue($this->workspaceId, $this->issue->id());
        self::assertSame('skipped', $runs[0]->state()->value);
        self::assertSame('request rate reached (5 requests in the last minute, limit 5)', $runs[0]->reason());
        self::assertSame([], $this->executor->executions);
    }

    public function testSkipsWhenTheTokenRateIsReached(): void
    {
        $this->agent->changeLimits(0, 0, 1_000);
        $this->agents->update($this->agent);
        $this->recordUsage(0, 1, 1_000);
        $this->attachPending();
        $this->sweep();

        $runs = $this->runs->forIssue($this->workspaceId, $this->issue->id());
        self::assertSame('skipped', $runs[0]->state()->value);
        self::assertSame('token rate reached (1000 tokens in the last minute, limit 1000)', $runs[0]->reason());
        self::assertSame([], $this->executor->executions);
    }

    public function testStylesAgentCommentsWithTheProfile(): void
    {
        $this->styler = new PrefixTextStyler();
        $this->executor->comments = ['raw comment'];
        $this->attachPending();
        $this->sweep();

        $comments = $this->comments->forIssue($this->workspaceId, $this->issue->id());
        self::assertNotEmpty($comments);
        self::assertStringContainsString('STYLED: raw comment', $comments[0]->body());
    }

    public function testSucceededRunAdvancesTheIssueThroughTheAgentTransition(): void
    {
        $this->seedTransition($this->inboxId, $this->refinedId, TransitionActor::Agent);
        $this->attachPending();
        $this->sweep();

        $runs = $this->runs->forIssue($this->workspaceId, $this->issue->id());
        self::assertSame('succeeded', $runs[0]->state()->value);
        self::assertSame(
            $this->refinedId->value(),
            $this->issues->forWorkspace($this->workspaceId)[0]->statusId()->value(),
        );
    }

    public function testAdvancementWaitsWhileUndoneSubtasksRemain(): void
    {
        $this->seedTransition($this->inboxId, $this->refinedId, TransitionActor::Agent);
        $this->attachPending();
        $this->seedChildIssue('KAN-2');
        $this->sweep();

        $runs = $this->runs->forIssue($this->workspaceId, $this->issue->id());
        self::assertSame('succeeded', $runs[0]->state()->value);
        self::assertSame(
            $this->inboxId->value(),
            $this->issues->forWorkspace($this->workspaceId)[0]->statusId()->value(),
        );
    }

    public function testWaitingParentAdvancesWhenTheLastSubtaskIsDone(): void
    {
        $this->seedTransition($this->inboxId, $this->refinedId, TransitionActor::Agent);
        $this->seedTransition($this->refinedId, $this->testingId, TransitionActor::Agent);
        $this->seedChildIssue('KAN-2', $this->doneId);
        $this->attachPending();
        $this->sweep();

        self::assertSame(
            $this->refinedId->value(),
            $this->issues->forWorkspace($this->workspaceId)[0]->statusId()->value(),
        );

        $child = $this->issues->find($this->workspaceId, new IssueKey('KAN-2')) ?? self::fail('child vanished');
        $child->touch(new DateTimeImmutable('+1 second'));
        $this->issues->update($child);
        $this->sweep();

        self::assertSame(
            $this->testingId->value(),
            $this->issues->forWorkspace($this->workspaceId)[0]->statusId()->value(),
        );
    }

    public function testWaitingParentDoesNotCrawlForwardWithoutNewChildActivity(): void
    {
        $this->seedTransition($this->refinedId, $this->testingId, TransitionActor::Agent);
        $this->seedTransition($this->testingId, $this->doneId, TransitionActor::Agent);
        $this->seedChildIssue('KAN-2', $this->doneId);
        $this->sweepWithParentRefined();
        $this->sweep();

        self::assertSame(
            $this->testingId->value(),
            $this->issues->forWorkspace($this->workspaceId)[0]->statusId()->value(),
        );
    }

    public function testRequestedRunRetriesAfterAFailedRun(): void
    {
        $this->attachPending();
        $failed = new Run(RunId::generate(), $this->workspaceId, $this->agent->id(), $this->issue->id());
        $failed->start('old prompt', new DateTimeImmutable('-5 minutes'), 1800);
        $failed->complete(Outcome::failed('boom'), new DateTimeImmutable('-4 minutes'));
        $this->runs->add($failed);

        $this->runs->add(new Run(
            RunId::generate(),
            $this->workspaceId,
            $this->agent->id(),
            $this->issue->id(),
        ));

        $this->sweep();

        $runs = $this->runs->forIssue($this->workspaceId, $this->issue->id());
        self::assertCount(2, $runs);
        self::assertSame('failed', $runs[0]->state()->value);
        self::assertSame('succeeded', $runs[1]->state()->value);
        self::assertCount(1, $this->executor->executions);
    }

    public function testRequestedRunSkipsWhenTheWorkdirIsScratch(): void
    {
        $this->runs->add(new Run(
            RunId::generate(),
            $this->workspaceId,
            $this->agent->id(),
            $this->issue->id(),
        ));

        $this->sweep();

        $runs = $this->runs->forIssue($this->workspaceId, $this->issue->id());
        self::assertCount(1, $runs);
        self::assertSame('skipped', $runs[0]->state()->value);
        self::assertSame('the issue workdir is not bound yet (scratch)', $runs[0]->reason());
        self::assertCount(0, $this->executor->executions);
    }

    public function testFailsAReclaimedRun(): void
    {
        $run = new Run(
            RunId::generate(),
            $this->workspaceId,
            $this->agent->id(),
            $this->issue->id(),
            RunState::Claimed,
            null,
            3,
            new DateTimeImmutable('-10 seconds'),
        );
        $this->runs->add($run);
        $this->attachPending();

        $this->sweep();

        $runs = $this->runs->forIssue($this->workspaceId, $this->issue->id());
        self::assertCount(1, $runs);
        self::assertSame('failed', $runs[0]->state()->value);
        self::assertSame('the run lost its lease', $runs[0]->reason());
        self::assertSame('timeout', $runs[0]->failureKind());
    }

    private function failRunWithActualCost(StatusId $statusId, int $actualMicros): void
    {
        $run = new Run(
            RunId::generate(),
            $this->workspaceId,
            $this->agent->id(),
            $this->issue->id(),
            RunState::Claimed,
            null,
            1,
        );
        $run->attachStatus($statusId);
        $run->start('prior attempt', new DateTimeImmutable('-1 minute'), 1800);
        $run->complete(Outcome::failed('prior failure'), new DateTimeImmutable('-1 minute'));
        $this->runs->add($run);
        (new DoctrineRunUsageRepository($this->entityManager, new RunUsageRecordMapper()))->record(new RunUsage(
            RunUsageId::generate(),
            $run->id(),
            $this->workspaceId,
            $this->agent->id(),
            $this->issue->id(),
            new ModelId('ens26.1-flash'),
            new ModelUsage('glm-5.3-flash', UsagePlan::Paid, 1, 0, 0, 0, 0, 0, $actualMicros),
            $actualMicros,
            new DateTimeImmutable(),
        ));
    }

    private function recordUsage(
        int $chargedMicros,
        int $requests = 1,
        int $inputTokens = 0,
        ?DateTimeImmutable $at = null,
    ): void {
        (new DoctrineRunUsageRepository($this->entityManager, new RunUsageRecordMapper()))->record(new RunUsage(
            RunUsageId::generate(),
            RunId::generate(),
            $this->workspaceId,
            $this->agent->id(),
            $this->issue->id(),
            new ModelId('ens26.1-flash'),
            new ModelUsage('glm-5.3-flash', UsagePlan::Paid, $requests, $inputTokens, 0, 0, 0, 0, 0),
            $chargedMicros,
            $at ?? new DateTimeImmutable(),
        ));
    }

    private function sweep(): void
    {
        $wip = new WipGuard($this->issues, $this->statuses, $this->workflows);
        (new ExecuteSweep(
            $this->workspaces,
            $this->agents,
            $this->statuses,
            $this->issues,
            $this->workdirs,
            $this->repositories,
            $this->vcs,
            $this->runs,
            new DoctrineStageFailureRepository($this->entityManager),
            $this->paths,
            $this->storage,
            $this->executor,
            new PromptComposer(),
            new AdvanceIssue(
                $this->issues,
                $this->statuses,
                new DoctrineTransitionRepository($this->entityManager, new TransitionRecordMapper()),
                new DoctrineIssueEventRepository($this->entityManager, new IssueEventRecordMapper()),
                $wip,
            ),
            $this->pullRequests,
            $this->roleRepository,
            new ReportStage(
                $this->issues,
                $this->comments,
                new DoctrineIssueEventRepository($this->entityManager, new IssueEventRecordMapper()),
                $this->agents,
                $this->roleRepository,
            ),
            new ReadAgentOutcome(),
            (new YamlModelCatalog(dirname(__DIR__, 3) . '/config/models.yaml'))->load(),
            new DoctrineRunUsageRepository($this->entityManager, new RunUsageRecordMapper()),
            new ResolveProfile($this->profiles),
            $this->styler,
            $this->issueTypes,
            $this->childIssues(),
            null,
            $wip,
        ))->execute();
    }

    private function childIssues(): CreateChildIssue
    {
        $guard = new WorkspaceGuard(
            $this->workspaces,
            new DoctrineMembershipRepository($this->entityManager, new MembershipRecordMapper()),
        );
        $fields = new DoctrineFieldDefinitionRepository($this->entityManager, new FieldDefinitionRecordMapper());
        $events = new DoctrineIssueEventRepository($this->entityManager, new IssueEventRecordMapper());
        $createIssue = new CreateIssue(
            $this->issues,
            $this->issueTypes,
            $this->statuses,
            $fields,
            $events,
            new DoctrineIssueKeyGenerator($this->entityManager),
            $this->workdirs,
            new DoctrineGitRepositories($this->entityManager, new GitRepositoryRecordMapper()),
            new ValidateFieldValues(),
            $guard,
        );

        return new CreateChildIssue($this->issueTypes, $this->workspaces, $fields, $createIssue);
    }

    public function testResolvesAConflictingWorkdirBackToBound(): void
    {
        $this->attachPending();
        $this->vcs->prepareFailure = 'git clone failed: boom';
        $this->sweep();
        $this->vcs->prepareFailure = null;
        $workdir = $this->workdirs->find($this->workspaceId, $this->workdirId) ?? self::fail('the workdir vanished');

        $guard = new WorkspaceGuard(
            $this->workspaces,
            new DoctrineMembershipRepository($this->entityManager, new MembershipRecordMapper()),
        );
        $resolver = new ResolveWorkdirConflict($this->issues, $this->workdirs, $this->paths, $this->vcs, $guard);
        $resolver->execute($this->admin(), $this->workspaceId, $this->issue->key(), 'merge');

        self::assertSame(
            WorkdirState::Bound,
            $this->workdirs->find($this->workspaceId, $this->workdirId)?->state(),
        );
        self::assertSame(['merge'], $this->vcs->resolved);
    }

    private function admin(): User
    {
        return new User(
            UserId::generate(),
            new Login('runner'),
            new PasswordHash('svp-hash'),
            'Runner',
            admin: true,
        );
    }

    private function wip(): WipGuard
    {
        return new WipGuard($this->issues, $this->statuses, $this->workflows);
    }

    private function advance(): AdvanceIssue
    {
        return new AdvanceIssue(
            $this->issues,
            $this->statuses,
            new DoctrineTransitionRepository($this->entityManager, new TransitionRecordMapper()),
            new DoctrineIssueEventRepository($this->entityManager, new IssueEventRecordMapper()),
            $this->wip(),
        );
    }

    private function limitWorkflowWip(int $limit): void
    {
        $workflow = $this->workflows->find($this->workspaceId, $this->workflowId) ?? self::fail('workflow vanished');
        $workflow->changeWipLimit($limit);
        $this->workflows->update($workflow);
    }

    private function issueInInbox(string $key, ?string $parentKey = null): Issue
    {
        $issue = new Issue(
            IssueId::generate(),
            new IssueKey($key),
            $this->workspaceId,
            $this->issueTypeId,
            $this->inboxId,
            'Issue ' . $key,
            'A second issue.',
            'admin',
            null,
            new FieldValues(),
            parentKey: $parentKey === null ? null : new IssueKey($parentKey),
            workdirId: $this->workdirId,
            rank: 10,
        );
        $this->issues->add($issue);

        return $issue;
    }

    private function seedTransition(StatusId $from, StatusId $to, TransitionActor $actor): void
    {
        (new DoctrineTransitionRepository($this->entityManager, new TransitionRecordMapper()))->add(
            new Transition(TransitionId::generate(), $this->workspaceId, $this->workflowId, $from, $to, $actor),
        );
    }

    private function seedChildIssue(string $key, ?StatusId $statusId = null): Issue
    {
        $child = new Issue(
            IssueId::generate(),
            new IssueKey($key),
            $this->workspaceId,
            $this->issueTypeId,
            $statusId ?? $this->inboxId,
            'Subtask of the runner',
            'A child issue blocking the parent.',
            'admin',
            null,
            new FieldValues(),
            null,
            null,
            $this->issue->key(),
        );
        $this->issues->add($child);

        return $child;
    }

    /** Places the unbound parent directly in Refined, as a finished run would. */
    private function sweepWithParentRefined(): void
    {
        $parent = $this->issues->find($this->workspaceId, $this->issue->key())
            ?? self::fail('the issue vanished');
        $parent->moveTo($this->refinedId, new DateTimeImmutable('-1 minute'));
        $this->issues->update($parent);
        $this->sweep();
    }

    public function testFreezesAnonymousModeBeforePreparing(): void
    {
        $this->attachPending(PrivacyMode::Anonymous);
        $this->sweep();

        $workdir = $this->workdirs->find($this->workspaceId, $this->workdirId) ?? self::fail('workdir vanished');
        self::assertSame(PrivacyMode::Anonymous, $workdir->privacyMode());
        self::assertSame('feat/ship-the-runner', $workdir->branch()?->value());
        self::assertSame(['feat/ship-the-runner'], $this->vcs->preparedBranches);
        self::assertSame(['feat/ship-the-runner'], $this->vcs->publishedBranches);
    }

    public function testRequestedRunFreezesModeBeforePreparing(): void
    {
        $this->attachPending(PrivacyMode::Anonymous);
        $this->runs->add(new Run(
            RunId::generate(),
            $this->workspaceId,
            $this->agent->id(),
            $this->issue->id(),
        ));

        $this->sweep();

        $workdir = $this->workdirs->find($this->workspaceId, $this->workdirId) ?? self::fail('workdir vanished');
        self::assertSame(PrivacyMode::Anonymous, $workdir->privacyMode());
        self::assertSame('feat/ship-the-runner', $workdir->branch()?->value());
        self::assertSame(['feat/ship-the-runner'], $this->vcs->preparedBranches);
        self::assertSame(['feat/ship-the-runner'], $this->vcs->publishedBranches);
    }

    public function testChangingRepositoryBeforeStartUsesCurrentMode(): void
    {
        $this->attachPending(PrivacyMode::Anonymous);
        $this->changePrivacyMode(PrivacyMode::Default);
        $this->sweep();

        $workdir = $this->workdirs->find($this->workspaceId, $this->workdirId) ?? self::fail('workdir vanished');
        self::assertSame(PrivacyMode::Default, $workdir->privacyMode());
        self::assertSame('feat/KAN-1-ship-the-runner', $workdir->branch()?->value());
        self::assertSame(['feat/KAN-1-ship-the-runner'], $this->vcs->preparedBranches);
    }

    public function testChangingRepositoryAfterStartDoesNotAffectStartedWork(): void
    {
        $this->attachPending(PrivacyMode::Anonymous);
        $this->sweep();
        $this->changePrivacyMode(PrivacyMode::Default);
        $this->sweep();

        $workdir = $this->workdirs->find($this->workspaceId, $this->workdirId) ?? self::fail('workdir vanished');
        self::assertSame(PrivacyMode::Anonymous, $workdir->privacyMode());
        self::assertSame('feat/ship-the-runner', $workdir->branch()?->value());
        self::assertSame(['feat/ship-the-runner'], $this->vcs->preparedBranches);
    }

    public function testAppliesDefaultModeAndBranchWhenRepositoryHasNoExplicitConfiguration(): void
    {
        $this->attachPending();

        $this->sweep();

        $workdir = $this->workdirs->find($this->workspaceId, $this->workdirId) ?? self::fail('workdir vanished');
        self::assertSame(PrivacyMode::Default, $workdir->privacyMode());
        self::assertSame('feat/KAN-1-ship-the-runner', $workdir->branch()?->value());
        self::assertSame(['feat/KAN-1-ship-the-runner'], $this->vcs->preparedBranches);
        self::assertSame(['feat/KAN-1-ship-the-runner'], $this->vcs->publishedBranches);
    }

    public function testDerivedIssueInheritsFrozenPrivacyMode(): void
    {
        $this->attachPending(PrivacyMode::Anonymous);
        $this->sweep();
        $this->changePrivacyMode(PrivacyMode::Default);
        $child = $this->issueInInbox('KAN-2', $this->issue->key()->value());
        $this->sweep();

        $workdir = $this->workdirs->find($this->workspaceId, $this->workdirId) ?? self::fail('workdir vanished');
        self::assertSame(PrivacyMode::Anonymous, $workdir->privacyMode());
        self::assertSame('feat/ship-the-runner', $workdir->branch()?->value());
        $runs = $this->runs->forIssue($this->workspaceId, $child->id());
        self::assertCount(1, $runs);
        self::assertSame('succeeded', $runs[0]->state()->value);
    }

    public function testAnonymousSweepPublishesNeutralMessageAndKeepsBoardComments(): void
    {
        $this->attachPending(PrivacyMode::Anonymous);
        $this->executor->comments = ['A refinement from the coder'];

        $this->sweep();

        self::assertCount(1, $this->vcs->messages);
        $message = $this->vcs->messages[0];
        self::assertSame('feat: Ship the runner', $message->subject());
        self::assertSame('', $message->body());
        self::assertSame('Automation', $message->authorName());
        self::assertSame('automation@noreply.invalid', $message->authorEmail());
        self::assertSame(['KAN-1'], $this->pullRequests->opened);
        self::assertSame([], $this->pullRequests->commented);
        self::assertCount(1, $this->comments->forIssue($this->workspaceId, $this->issue->id()));
        $events = new DoctrineIssueEventRepository($this->entityManager, new IssueEventRecordMapper());
        $history = $events->forIssue($this->workspaceId, $this->issue->id());
        $commentEvents = array_values(array_filter($history, static fn($event): bool => $event->type() === IssueEventType::Comment));
        self::assertCount(1, $commentEvents);
        self::assertSame('Kaio', $commentEvents[0]->actor());
    }

    public function testAnonymousSweepBlocksPublishWhenInternalFilesChange(): void
    {
        $this->attachPending(PrivacyMode::Anonymous);
        $path = $this->paths->path($this->workspaceId, $this->workdirId);
        mkdir($path . '/.ens', 0775, true);
        file_put_contents($path . '/.ens/rules.md', 'internal');

        try {
            $this->sweep();

            self::assertSame([], $this->vcs->publishedBranches);
            self::assertSame([], $this->pullRequests->opened);
            $run = $this->runs->forIssue($this->workspaceId, $this->issue->id())[0];
            self::assertSame('failed', $run->state()->value);
            self::assertStringContainsString('.ens', (string) $run->reason());
        } finally {
            unlink($path . '/.ens/rules.md');
            rmdir($path . '/.ens');
        }
    }

    public function testAnonymousSweepBlocksPreserveWhenFailedStageChangesInternalFiles(): void
    {
        $this->attachPending(PrivacyMode::Anonymous);
        $path = $this->paths->path($this->workspaceId, $this->workdirId);
        $this->executor->failure = 'the stage failed';
        $this->executor->internalWrite = '.ens/rules.md';

        try {
            $this->sweep();

            self::assertSame([], $this->vcs->preserved);
            self::assertSame([], $this->vcs->publishedBranches);
            self::assertSame([], $this->pullRequests->opened);
            $run = $this->runs->forIssue($this->workspaceId, $this->issue->id())[0];
            self::assertSame('failed', $run->state()->value);
            self::assertStringContainsString('.ens', (string) $run->reason());
        } finally {
            @unlink($path . '/.ens/rules.md');
            @rmdir($path . '/.ens');
        }
    }

    public function testAlreadyStartedArtifactsKeepTheirPrivacyModeAndBranch(): void
    {
        $repository = $this->repository(PrivacyMode::Anonymous);
        $this->workdirs->update(new Workdir(
            $this->workdirId,
            $this->workspaceId,
            $this->issue->id(),
            WorkdirKind::Repository,
            $repository->id(),
            'feat/existing-artifact',
            WorkdirState::Bound,
            privacyMode: PrivacyMode::Default,
        ));
        $this->sweep();

        $workdir = $this->workdirs->find($this->workspaceId, $this->workdirId) ?? self::fail('workdir vanished');
        self::assertSame(PrivacyMode::Default, $workdir->privacyMode());
        self::assertSame('feat/existing-artifact', $workdir->branch()?->value());
        self::assertSame([], $this->vcs->preparedBranches);
        self::assertSame(['feat/existing-artifact'], $this->vcs->publishedBranches);
    }

    private function changePrivacyMode(PrivacyMode $privacyMode): void
    {
        $workdir = $this->workdirs->find($this->workspaceId, $this->workdirId) ?? self::fail('workdir vanished');
        $repositoryId = $workdir->repositoryId() ?? self::fail('workdir has no repository');
        $repository = $this->repositories->find($this->workspaceId, $repositoryId) ?? self::fail('repository vanished');
        $repository->changePrivacyMode($privacyMode);
        $this->repositories->update($repository);
    }

    private function bindWorkdir(): void
    {
        $repository = $this->repository(PrivacyMode::Default);
        $bound = new Workdir(
            $this->workdirId,
            $this->workspaceId,
            $this->issue->id(),
            WorkdirKind::Repository,
            $repository->id(),
            'agent/KAN-1',
            WorkdirState::Bound,
        );
        $this->workdirs->update($bound);
    }

    private function attachPending(PrivacyMode $privacyMode = PrivacyMode::Default): void
    {
        $repository = $this->repository($privacyMode);
        $this->workdirs->update(new Workdir(
            $this->workdirId,
            $this->workspaceId,
            $this->issue->id(),
            WorkdirKind::Repository,
            $repository->id(),
            'agent/KAN-1',
            WorkdirState::Pending,
            privacyMode: null,
        ));
    }

    private function repository(PrivacyMode $privacyMode): GitRepository
    {
        $repository = new GitRepository(
            GitRepositoryId::generate(),
            $this->workspaceId,
            'repo-' . bin2hex(random_bytes(4)),
            Provider::GitHub,
            'https://github.com/acme/app.git',
            'main',
            privacyMode: $privacyMode,
        );
        $this->repositories->add($repository);

        return $repository;
    }

    public function testABusyAgentIsNotPickedForAnotherIssue(): void
    {
        $free = new Agent(AgentId::generate(), $this->workspaceId, new TeamId($this->teamId), 'Sanji');
        $free->assignRoles(new RoleIds([$this->coderRoleId]));
        $this->agents->add($free);
        $busyRun = new Run(
            RunId::generate(),
            $this->workspaceId,
            $this->agent->id(),
            IssueId::generate(),
            RunState::Running,
            leaseExpiresAt: new DateTimeImmutable('+1 hour'),
            startedAt: new DateTimeImmutable(),
        );
        $this->runs->add($busyRun);
        $this->attachPending();
        $this->sweep();

        $runs = $this->runs->forIssue($this->workspaceId, $this->issue->id());
        self::assertCount(1, $runs);
        self::assertSame($free->id()->value(), $runs[0]->agentId()->value());
        self::assertNotSame($this->agent->id()->value(), $runs[0]->agentId()->value());
    }

    public function testPendingWorkdirIsPreparedThenRun(): void
    {
        $this->attachPending();
        $this->sweep();

        $runs = $this->runs->forIssue($this->workspaceId, $this->issue->id());
        self::assertCount(1, $runs);
        self::assertSame('succeeded', $runs[0]->state()->value);
        self::assertNotNull($this->workdirs->find($this->workspaceId, $this->workdirId)?->state());
        self::assertSame('bound', $this->workdirs->find($this->workspaceId, $this->workdirId)->state()->value);
        self::assertSame([$this->paths->path($this->workspaceId, $this->workdirId)], $this->vcs->prepared);
        self::assertSame([$this->paths->path($this->workspaceId, $this->workdirId)], $this->executor->executions);
        self::assertSame('https://github.com/acme/app/pull/1', $runs[0]->pullRequestUrl());
        self::assertSame(['KAN-1'], $this->pullRequests->opened);
        $message = $this->vcs->messages[0] ?? self::fail('commit message was not built');
        self::assertSame('feat(Kaio/KAN-1): Ship the runner', $message->subject());
        self::assertSame('Kaio', $message->authorName());
        self::assertStringContainsString('Agent: Kaio', $message->body());
        self::assertStringContainsString('Role: Coder', $message->body());
    }

    public function testPullRequestFailureFailsTheRun(): void
    {
        $this->attachPending();
        $this->pullRequests->failure = 'GitHub rejected the pull request (422): No commits between main and agent/KAN-1';
        $this->sweep();

        $runs = $this->runs->forIssue($this->workspaceId, $this->issue->id());
        self::assertCount(1, $runs);
        self::assertSame('failed', $runs[0]->state()->value);
        self::assertStringContainsString('GitHub rejected the pull request', (string) $runs[0]->reason());
        self::assertNull($runs[0]->pullRequestUrl());
    }

    public function testFailedPreparationConflictsTheWorkdirWithVisibleReason(): void
    {
        $this->attachPending();
        $this->vcs->prepareFailure = 'not a git repository';
        $this->sweep();

        $runs = $this->runs->forIssue($this->workspaceId, $this->issue->id());
        self::assertCount(1, $runs);
        self::assertSame('skipped', $runs[0]->state()->value);
        self::assertSame('workdir preparation failed: not a git repository', $runs[0]->reason());
        self::assertSame('conflict', $this->workdirs->find($this->workspaceId, $this->workdirId)->state()->value);
        self::assertSame([], $this->executor->executions);

        $this->vcs->prepareFailure = null;
        $this->sweep();
        self::assertSame([], $this->executor->executions);
        self::assertSame('conflict', $this->workdirs->find($this->workspaceId, $this->workdirId)->state()->value);
        self::assertSame(
            'the issue workdir is in conflict',
            $this->runs->forIssue($this->workspaceId, $this->issue->id())[1]->reason(),
        );
    }

    public function testPublishFailureFailsTheRunWithReason(): void
    {
        $this->attachPending();
        $this->vcs->publishFailure = 'remote rejected';
        $this->sweep();

        $runs = $this->runs->forIssue($this->workspaceId, $this->issue->id());
        self::assertSame('failed', $runs[0]->state()->value);
        self::assertSame('the branch was not published: remote rejected', $runs[0]->reason());
    }


    public function testOnlyOneAgentPerStageRunsAndTheAssigneeIsSet(): void
    {
        $second = new Agent(AgentId::generate(), $this->workspaceId, new TeamId($this->teamId), 'Second Coder', 'Another builder.');
        $second->assignRoles(new RoleIds([$this->coderRoleId]));
        $this->agents->add($second);
        $this->attachPending();

        $this->sweep();

        self::assertCount(1, $this->runs->forIssue($this->workspaceId, $this->issue->id()));
        self::assertCount(1, $this->executor->executions);
        $issue = $this->issues->find($this->workspaceId, $this->issue->key()) ?? self::fail('issue vanished');
        self::assertNotNull($issue->assigneeId());
        self::assertContains($issue->assigneeId(), [$this->agent->id()->value(), $second->id()->value()]);
    }

    public function testPromptNamesTheRoleStageAndOutcomeCommands(): void
    {
        $this->attachPending();
        $this->sweep();

        $prompt = $this->executor->prompts[0] ?? self::fail('prompt was not composed');
        self::assertStringContainsString('Status: Inbox', $prompt);
        self::assertStringContainsString('Role: Coder', $prompt);
        self::assertStringContainsString('ens block --reason', $prompt);
        self::assertStringContainsString('ens comment --body', $prompt);
        self::assertStringContainsString('in en', $prompt);
        self::assertStringContainsString('Definition of done', $prompt);
    }

    public function testThePromptCarriesTheLatestFeedbackForTheImplementer(): void
    {
        $this->comments->add(new IssueComment(
            IssueCommentId::generate(),
            $this->workspaceId,
            $this->issue->id(),
            'Kento Nanami',
            'Blocking: fix the race in readIssue.',
        ));
        $this->attachPending();
        $this->sweep();

        $prompt = $this->executor->prompts[0] ?? self::fail('prompt was not composed');
        self::assertStringContainsString('Blocking: fix the race in readIssue.', $prompt);
    }

    public function testAgentCommentsAreStoredWithTheAgentIdentity(): void
    {
        $this->attachPending();
        $this->executor->comments = ['A refinement from the coder'];

        $this->sweep();

        $comments = $this->comments->forIssue($this->workspaceId, $this->issue->id());
        self::assertCount(1, $comments);
        self::assertSame('Kaio', $comments[0]->author());
        self::assertSame('**Kaio (Coder):** A refinement from the coder', $comments[0]->body());
        self::assertSame(['**Kaio (Coder):** A refinement from the coder'], $this->pullRequests->commented);
    }

    public function testPoDescriptionIsStoredWithTheAgentIdentityAndHistory(): void
    {
        [$statusId] = $this->addStage('Product Owner', ['interactive' => true]);
        $this->seedTransition($statusId, $this->inboxId, TransitionActor::Agent);
        $this->moveIssueTo($statusId);
        $this->attachPending();
        $this->executor->description = 'Refined scope from the Product Owner.';

        $this->sweep();

        $stored = $this->issues->find($this->workspaceId, $this->issue->key()) ?? self::fail('issue vanished');
        self::assertSame('Refined scope from the Product Owner.', $stored->description());

        $events = new DoctrineIssueEventRepository($this->entityManager, new IssueEventRecordMapper());
        $history = $events->forIssue($this->workspaceId, $this->issue->id());
        $description = array_values(array_filter($history, static fn($event): bool => $event->type() === IssueEventType::Description));
        self::assertCount(1, $description);
        $runs = $this->runs->forIssue($this->workspaceId, $this->issue->id());
        $agent = $this->agents->find($this->workspaceId, $runs[0]->agentId()) ?? self::fail('agent vanished');
        self::assertSame($agent->name(), $description[0]->actor());
        self::assertNotSame('admin', $description[0]->actor());
    }

    public function testNonInteractiveAgentCannotRewriteTheDescription(): void
    {
        $this->attachPending();
        $before = $this->issues->find($this->workspaceId, $this->issue->key()) ?? self::fail('issue vanished');
        $this->executor->description = 'Coder should not change the scope.';

        $this->sweep();

        $stored = $this->issues->find($this->workspaceId, $this->issue->key()) ?? self::fail('issue vanished');
        self::assertSame($before->description(), $stored->description());
    }

    public function testPoStageDoesNotPublishAndDiscardsLocalEdits(): void
    {
        [$statusId] = $this->addStage('Product Owner', ['interactive' => true]);
        $this->seedTransition($statusId, $this->inboxId, TransitionActor::Agent);
        $this->moveIssueTo($statusId);
        $this->attachPending();

        $this->sweep();

        $runs = $this->runs->forIssue($this->workspaceId, $this->issue->id());
        self::assertCount(1, $runs);
        self::assertSame('succeeded', $runs[0]->state()->value);
        self::assertSame([], $this->vcs->published);
        self::assertCount(1, $this->vcs->discarded);
        $stored = $this->issues->find($this->workspaceId, $this->issue->key()) ?? self::fail('issue vanished');
        self::assertSame($this->inboxId->value(), $stored->statusId()->value());
    }

    public function testReviewApprovalMarksReadyForMergeWithoutPublishing(): void
    {
        [$reviewId] = $this->addStage('Reviewer', ['review' => true]);
        $merger = $this->addMerger('Merger');
        $this->seedTransition($reviewId, $this->testingId, TransitionActor::Agent);
        $this->moveIssueTo($reviewId);
        $this->attachPending();
        $this->executor->outcome = ['outcome' => 'review_approved', 'reason' => 'looks good'];

        $this->sweep();

        $runs = $this->runs->forIssue($this->workspaceId, $this->issue->id());
        self::assertCount(1, $runs);
        self::assertSame('succeeded', $runs[0]->state()->value);
        $stored = $this->issues->find($this->workspaceId, $this->issue->key()) ?? self::fail('issue vanished');
        self::assertSame($reviewId->value(), $stored->statusId()->value());
        self::assertTrue($stored->readyToMerge());
        self::assertSame($merger->id()->value(), $stored->assigneeId());
        self::assertSame([], $this->vcs->published);
        self::assertCount(1, $this->vcs->discarded);
    }

    public function testChangesRequestedMovesTheIssueToFixing(): void
    {
        [$reviewId] = $this->addStage('Reviewer', ['review' => true]);
        [$fixId] = $this->addStage('Fixing', ['implement' => true]);
        $this->seedTransition($reviewId, $fixId, TransitionActor::Agent);
        $this->moveIssueTo($reviewId);
        $this->attachPending();
        $this->executor->outcome = ['outcome' => 'changes_requested', 'reason' => 'needs a test'];

        $this->sweep();

        $runs = $this->runs->forIssue($this->workspaceId, $this->issue->id());
        self::assertCount(1, $runs);
        self::assertSame('succeeded', $runs[0]->state()->value);
        $stored = $this->issues->find($this->workspaceId, $this->issue->key()) ?? self::fail('issue vanished');
        self::assertSame($fixId->value(), $stored->statusId()->value());
        self::assertFalse($stored->blocked());
    }

    public function testReviewStageRunsTheReviewerAndWaitsForMerge(): void
    {
        $teamId = new TeamId($this->teamId);
        $coderRole = new Role(RoleId::generate(), $this->workspaceId, $teamId, 'Coder', '', false, false, implement: true);
        $reviewRole = new Role(RoleId::generate(), $this->workspaceId, $teamId, 'Tech Lead', '', false, false, review: true);
        $this->roleRepository->add($coderRole);
        $this->roleRepository->add($reviewRole);
        $reviewer = new Agent(AgentId::generate(), $this->workspaceId, $teamId, 'Reviewer', 'A teammate.');
        $reviewer->assignRoles(new RoleIds([$reviewRole->id()]));
        $this->agents->add($reviewer);
        $coder = new Agent(AgentId::generate(), $this->workspaceId, $teamId, 'Coder', 'A teammate.');
        $coder->assignRoles(new RoleIds([$coderRole->id()]));
        $this->agents->add($coder);
        $reviewId = StatusId::generate();
        $this->statuses->add(new Status(
            $reviewId,
            $this->workspaceId,
            $this->workflowId,
            Slug::fromName('Review'),
            'Review',
            StatusType::Transitional,
            '#4c9aff',
            new Position(100),
            null,
            null,
            new RoleIds([$coderRole->id(), $reviewRole->id()]),
        ));
        $this->seedTransition($reviewId, $this->testingId, TransitionActor::Agent);
        $this->issue->assign($coder->id()->value());
        $this->issues->update($this->issue);
        $this->moveIssueTo($reviewId);
        $this->attachPending();
        $this->executor->outcome = ['outcome' => 'review_approved', 'reason' => 'looks good'];

        $this->sweep();

        $runs = $this->runs->forIssue($this->workspaceId, $this->issue->id());
        self::assertCount(1, $runs);
        self::assertSame('succeeded', $runs[0]->state()->value);
        self::assertSame($reviewer->id()->value(), $runs[0]->agentId()->value());
        $stored = $this->issues->find($this->workspaceId, $this->issue->key()) ?? self::fail('issue vanished');
        self::assertSame($reviewId->value(), $stored->statusId()->value());
        self::assertTrue($stored->readyToMerge());
        self::assertSame([], $this->vcs->published);
    }

    public function testQaPassKeepsTheIssueForMerge(): void
    {
        [$testId] = $this->addStage('Quality Assurance', ['test' => true]);
        $merger = $this->addMerger('Merger');
        $this->moveIssueTo($testId);
        $this->attachPending();
        $this->executor->outcome = ['outcome' => 'test_passed', 'reason' => ''];

        $this->sweep();

        $runs = $this->runs->forIssue($this->workspaceId, $this->issue->id());
        self::assertCount(1, $runs);
        self::assertSame('succeeded', $runs[0]->state()->value);
        $stored = $this->issues->find($this->workspaceId, $this->issue->key()) ?? self::fail('issue vanished');
        self::assertSame($testId->value(), $stored->statusId()->value());
        self::assertTrue($stored->readyToMerge());
        self::assertSame($merger->id()->value(), $stored->assigneeId());
        self::assertSame([], $this->vcs->published);
        self::assertCount(1, $this->vcs->discarded);
        $comments = $this->comments->forIssue($this->workspaceId, $this->issue->id());
        self::assertStringContainsString('QA passed', $comments[0]->body());

        $this->sweep();
        self::assertCount(1, $this->runs->forIssue($this->workspaceId, $this->issue->id()));
    }

    public function testQaFailureCreatesFixSubtaskAndMovesToRejected(): void
    {
        [$testId] = $this->addStage('Quality Assurance', ['test' => true]);
        $rejectedId = $this->addReworkFlow($testId);
        $this->moveIssueTo($testId);
        $this->attachPending();
        $this->executor->outcome = [
            'outcome' => 'test_failed',
            'reason' => 'tests are red',
            'findings' => ['failing login test', 'audit event missing'],
        ];

        $this->sweep();

        $runs = $this->runs->forIssue($this->workspaceId, $this->issue->id());
        self::assertCount(1, $runs);
        self::assertSame('succeeded', $runs[0]->state()->value);
        self::assertStringContainsString('rework', (string) $runs[0]->message());
        $issue = $this->issues->find($this->workspaceId, $this->issue->key()) ?? self::fail('issue vanished');
        self::assertSame($rejectedId->value(), $issue->statusId()->value());
        self::assertFalse($issue->blocked());
        self::assertSame(0, (int) $this->entityManager->getConnection()->fetchOne('SELECT COUNT(*) FROM stage_failures'));
        $children = $this->issues->forChildren($this->workspaceId, $this->issue->key());
        self::assertCount(1, $children);
        self::assertStringContainsString('Fix:', $children[0]->summary());
        self::assertStringContainsString('- [ ] 1. failing login test', $children[0]->description());
        self::assertStringContainsString('- [ ] 2. audit event missing', $children[0]->description());
        $comments = $this->comments->forIssue($this->workspaceId, $this->issue->id());
        self::assertStringContainsString('Rejection opened fix subtask', $comments[count($comments) - 1]->body());
    }

    public function testVerificationFailureCreatesHotfixAndMovesToHotfixing(): void
    {
        [$verifyId] = $this->addStage('Deploy Verifier', ['test' => true]);
        $hotfixingId = $this->addHotfixFlow($verifyId);
        $this->moveIssueTo($verifyId);
        $this->attachPending();
        $this->executor->outcome = [
            'outcome' => 'test_failed',
            'reason' => 'smoke tests failed',
            'findings' => ['health check returns 500'],
        ];

        $this->sweep();

        $issue = $this->issues->find($this->workspaceId, $this->issue->key()) ?? self::fail('issue vanished');
        self::assertSame($hotfixingId->value(), $issue->statusId()->value());
        self::assertFalse($issue->blocked());
        self::assertSame(0, (int) $this->entityManager->getConnection()->fetchOne('SELECT COUNT(*) FROM stage_failures'));
        $children = $this->issues->forChildren($this->workspaceId, $this->issue->key());
        self::assertCount(1, $children);
        self::assertStringContainsString('Hotfix:', $children[0]->summary());
        self::assertStringContainsString('health check returns 500', $children[0]->description());
    }

    public function testCompletingTheFixSubtaskReturnsTheStoryToTesting(): void
    {
        [$testId] = $this->addStage('Quality Assurance', ['test' => true]);
        $this->addReworkFlow($testId);
        $this->moveIssueTo($testId);
        $this->attachPending();
        $this->executor->outcome = ['outcome' => 'test_failed', 'reason' => 'tests are red', 'findings' => ['fix me']];
        $this->sweep();

        $this->executor->outcome = null;
        $this->sweep();

        $parent = $this->issues->find($this->workspaceId, $this->issue->key()) ?? self::fail('issue vanished');
        self::assertSame($testId->value(), $parent->statusId()->value());
        $children = $this->issues->forChildren($this->workspaceId, $parent->key());
        self::assertCount(1, $children);
        self::assertSame($this->doneId->value(), $children[0]->statusId()->value());

        $this->executor->outcome = ['outcome' => 'test_passed', 'reason' => ''];
        $this->sweep();
        $parent = $this->issues->find($this->workspaceId, $this->issue->key()) ?? self::fail('issue vanished');
        self::assertTrue($parent->readyToMerge());
    }

    public function testQaWithoutAResultBlocks(): void
    {
        [$testId] = $this->addStage('Quality Assurance', ['test' => true]);
        $this->moveIssueTo($testId);
        $this->attachPending();

        $this->sweep();

        $runs = $this->runs->forIssue($this->workspaceId, $this->issue->id());
        self::assertCount(1, $runs);
        self::assertSame('failed', $runs[0]->state()->value);
        $issue = $this->issues->find($this->workspaceId, $this->issue->key()) ?? self::fail('issue vanished');
        self::assertTrue($issue->blocked());
        $comments = $this->comments->forIssue($this->workspaceId, $this->issue->id());
        self::assertStringContainsString('missing_result', $comments[0]->body());
    }

    public function testExecutionFailureBlocksAndCountsAttempts(): void
    {
        $this->addUnblocker('Lead');
        $this->attachPending();
        $this->executor->failure = 'open-warden failed: model unavailable';

        $this->sweep();

        $runs = $this->runs->forIssue($this->workspaceId, $this->issue->id());
        self::assertCount(1, $runs);
        self::assertSame(1, $runs[0]->attempt());
        self::assertSame('failed', $runs[0]->state()->value);
        self::assertSame('other', $runs[0]->failureKind());
        $issue = $this->issues->find($this->workspaceId, $this->issue->key()) ?? self::fail('issue vanished');
        self::assertTrue($issue->blocked());
        self::assertStringContainsString('attempt 1/3', (string) $issue->blockedReason());
        self::assertSame([], $this->vcs->published);
        self::assertCount(1, $this->vcs->preserved);
    }

    public function testArchivesAnIdlePublishedWorkdir(): void
    {
        $this->attachPending();
        $path = $this->paths->path($this->workspaceId, $this->workdirId);
        $this->paths->files[$path] = 1234;
        $workdir = $this->workdirs->find($this->workspaceId, $this->workdirId) ?? self::fail('workdir vanished');
        $workdir->markActive(new DateTimeImmutable('-10 days'));
        $this->workdirs->update($workdir);

        $report = (new ArchiveWorkdirs($this->workdirs, $this->issues, $this->runs, $this->statuses, $this->vcs, $this->paths))
            ->execute($this->workspaceId, new DateTimeImmutable(), 7);

        self::assertSame(1, $report->archived);
        self::assertSame(1234, $report->freedBytes);
        self::assertSame([$path], $this->paths->removed);
        self::assertSame(
            WorkdirStorage::Archived,
            $this->workdirs->find($this->workspaceId, $this->workdirId)?->storage(),
        );
    }

    public function testKeepsAnUnpublishedWorkdirWhenPreserveFails(): void
    {
        $this->attachPending();
        $path = $this->paths->path($this->workspaceId, $this->workdirId);
        $this->paths->files[$path] = 900;
        $workdir = $this->workdirs->find($this->workspaceId, $this->workdirId) ?? self::fail('workdir vanished');
        $workdir->markActive(new DateTimeImmutable('-10 days'));
        $this->workdirs->update($workdir);
        $this->vcs->publishedToRemote = false;
        $this->vcs->preserveFailure = 'push failed';

        $report = (new ArchiveWorkdirs($this->workdirs, $this->issues, $this->runs, $this->statuses, $this->vcs, $this->paths))
            ->execute($this->workspaceId, new DateTimeImmutable(), 7);

        self::assertSame(0, $report->archived);
        self::assertSame(1, $report->failed);
        self::assertSame([], $this->paths->removed);
        self::assertSame(
            WorkdirStorage::Hot,
            $this->workdirs->find($this->workspaceId, $this->workdirId)?->storage(),
        );
    }

    public function testArchivesTheWorktreeOfAnArchivedIssueImmediately(): void
    {
        $this->attachPending();
        $path = $this->paths->path($this->workspaceId, $this->workdirId);
        $this->paths->files[$path] = 500;
        $this->issue->archive(new DateTimeImmutable());
        $this->issues->update($this->issue);

        $report = (new ArchiveWorkdirs($this->workdirs, $this->issues, $this->runs, $this->statuses, $this->vcs, $this->paths))
            ->execute($this->workspaceId, new DateTimeImmutable(), 7);

        self::assertSame(1, $report->archived);
        self::assertSame([$path], $this->paths->removed);
    }

    public function testSkipsRunsWhenWorkspaceStorageQuotaIsExceeded(): void
    {
        $this->attachPending();
        $this->storage->bytes = PlanLimits::STORAGE_BYTES_PER_WORKSPACE;

        $this->sweep();

        $runs = $this->runs->forIssue($this->workspaceId, $this->issue->id());
        self::assertCount(1, $runs);
        self::assertSame('skipped', $runs[0]->state()->value);
        self::assertSame('workspace storage quota exceeded', $runs[0]->reason());
        self::assertSame([], $this->vcs->prepared);
    }

    public function testAdvancesThroughTheForwardBranchWhenAStageHasTwoAgentTargets(): void
    {
        $this->seedTransition($this->refinedId, $this->testingId, TransitionActor::Agent);
        $this->seedTransition($this->refinedId, $this->doneId, TransitionActor::Agent);
        $this->moveIssueTo($this->refinedId);
        $advance = new AdvanceIssue(
            $this->issues,
            $this->statuses,
            new DoctrineTransitionRepository($this->entityManager, new TransitionRecordMapper()),
            new DoctrineIssueEventRepository($this->entityManager, new IssueEventRecordMapper()),
            new WipGuard($this->issues, $this->statuses, $this->workflows),
        );

        $advance->afterRun($this->agent, $this->issue, AgentOutcome::none());

        $moved = $this->issues->find($this->workspaceId, $this->issue->key()) ?? self::fail('issue vanished');
        self::assertSame($this->testingId->value(), $moved->statusId()->value());
    }

    public function testDeliveredArchivesTheTreeOnlyWhenChildrenAreFinal(): void
    {
        $child = $this->seedChildIssue('KAN-2', $this->inboxId);
        $tree = new ArchiveDeliveredTree($this->issues, $this->statuses);
        self::assertFalse($tree->canDeliver($this->issue));

        $child->moveTo($this->doneId, new DateTimeImmutable());
        $this->issues->update($child);
        self::assertTrue($tree->canDeliver($this->issue));

        $tree->archive($this->issue, new DateTimeImmutable());

        self::assertTrue($this->issues->find($this->workspaceId, $this->issue->key())?->archived());
        self::assertTrue($this->issues->find($this->workspaceId, $child->key())?->archived());
    }

    private function moveIssueTo(StatusId $statusId): void
    {
        $this->issue->moveTo($statusId, new DateTimeImmutable());
        $this->issues->update($this->issue);
    }

    private function addReworkFlow(StatusId $from): StatusId
    {
        $fixType = new IssueType(
            IssueTypeId::generate(),
            $this->workspaceId,
            $this->workflowId,
            new Slug('fix'),
            'Fix',
            new Level(2),
            new IssueTypeColor('#57d9a3'),
            new Position(20),
        );
        $this->issueTypes->add($fixType);
        $rejected = new Status(
            StatusId::generate(),
            $this->workspaceId,
            $this->workflowId,
            new Slug('rejected'),
            'Rejected',
            StatusType::Transitional,
            '#ffab00',
            new Position(45),
            roleIds: new RoleIds(),
            decomposes: true,
            childIssueTypeId: $fixType->id(),
        );
        $this->statuses->add($rejected);
        $transitions = new DoctrineTransitionRepository($this->entityManager, new TransitionRecordMapper());
        $transitions->add(new Transition(
            TransitionId::generate(),
            $this->workspaceId,
            $this->workflowId,
            $from,
            $rejected->id(),
            TransitionActor::Agent,
            new Slug('test-failed'),
            name: 'reject',
        ));
        $transitions->add(new Transition(
            TransitionId::generate(),
            $this->workspaceId,
            $this->workflowId,
            $rejected->id(),
            $from,
            TransitionActor::Agent,
            name: 'fixed',
        ));
        $transitions->add(new Transition(
            TransitionId::generate(),
            $this->workspaceId,
            $this->workflowId,
            $this->inboxId,
            $this->doneId,
            TransitionActor::Agent,
            name: 'done',
        ));

        return $rejected->id();
    }

    private function addHotfixFlow(StatusId $from): StatusId
    {
        $hotfixType = new IssueType(
            IssueTypeId::generate(),
            $this->workspaceId,
            $this->workflowId,
            new Slug('hotfix'),
            'Hotfix',
            new Level(2),
            new IssueTypeColor('#57d9a3'),
            new Position(21),
        );
        $this->issueTypes->add($hotfixType);
        $hotfixing = new Status(
            StatusId::generate(),
            $this->workspaceId,
            $this->workflowId,
            new Slug('hotfixing'),
            'Hotfixing',
            StatusType::Transitional,
            '#ffab00',
            new Position(46),
            roleIds: new RoleIds(),
            decomposes: true,
            childIssueTypeId: $hotfixType->id(),
        );
        $this->statuses->add($hotfixing);
        $transitions = new DoctrineTransitionRepository($this->entityManager, new TransitionRecordMapper());
        $transitions->add(new Transition(
            TransitionId::generate(),
            $this->workspaceId,
            $this->workflowId,
            $from,
            $hotfixing->id(),
            TransitionActor::Agent,
            new Slug('test-failed'),
            name: 'hotfix',
        ));
        $transitions->add(new Transition(
            TransitionId::generate(),
            $this->workspaceId,
            $this->workflowId,
            $hotfixing->id(),
            $this->doneId,
            TransitionActor::Agent,
            name: 'redeploy',
        ));
        $transitions->add(new Transition(
            TransitionId::generate(),
            $this->workspaceId,
            $this->workflowId,
            $this->inboxId,
            $this->doneId,
            TransitionActor::Agent,
            name: 'done',
        ));

        return $hotfixing->id();
    }

    /** @param array<string, bool> $flags */
    private function addStage(string $name, array $flags): array
    {
        $teamId = new TeamId($this->teamId);
        $role = new Role(
            RoleId::generate(),
            $this->workspaceId,
            $teamId,
            $name,
            '',
            $flags['unblock'] ?? false,
            $flags['interactive'] ?? false,
            implement: $flags['implement'] ?? false,
            review: $flags['review'] ?? false,
            test: $flags['test'] ?? false,
            merge: $flags['merge'] ?? false,
            deploy: $flags['deploy'] ?? false,
        );
        $this->roleRepository->add($role);
        $status = new Status(
            StatusId::generate(),
            $this->workspaceId,
            $this->workflowId,
            Slug::fromName($name),
            $name,
            StatusType::Transitional,
            '#4c9aff',
            new Position(100),
            null,
            null,
            new RoleIds([$role->id()]),
        );
        $this->statuses->add($status);
        $agent = new Agent(AgentId::generate(), $this->workspaceId, $teamId, $name . ' agent', 'A teammate.');
        $agent->assignRoles(new RoleIds([$role->id()]));
        $this->agents->add($agent);

        return [$status->id(), $agent->id()];
    }

    private function addMerger(string $name): Agent
    {
        $teamId = new TeamId($this->teamId);
        $role = new Role(RoleId::generate(), $this->workspaceId, $teamId, $name, '', false, false, merge: true);
        $this->roleRepository->add($role);
        $agent = new Agent(AgentId::generate(), $this->workspaceId, $teamId, $name, 'The merger.');
        $agent->assignRoles(new RoleIds([$role->id()]));
        $this->agents->add($agent);

        return $agent;
    }

    private function addCoderAgent(string $name): Agent
    {
        $agent = new Agent(AgentId::generate(), $this->workspaceId, new TeamId($this->teamId), $name, 'Another coder.');
        $agent->assignRoles(new RoleIds([$this->coderRoleId]));
        $this->agents->add($agent);

        return $agent;
    }

    private function addUnblocker(string $name, bool $coder = false): Agent
    {
        $teamId = new TeamId($this->teamId);
        $role = new Role(RoleId::generate(), $this->workspaceId, $teamId, $name, '', true);
        $this->roleRepository->add($role);
        $agent = new Agent(AgentId::generate(), $this->workspaceId, $teamId, $name, 'The unblocker.');
        $roleIds = $coder ? [$role->id(), $this->coderRoleId] : [$role->id()];
        $agent->assignRoles(new RoleIds($roleIds));
        $this->agents->add($agent);

        return $agent;
    }
}

final class RecordedVcs implements WorkdirVcs
{
    /** @var list<string> */
    public array $prepared = [];

    /** @var list<?string> */
    public array $preparedBranches = [];

    /** @var list<?string> */
    public array $publishedBranches = [];

    /** @var list<string> */
    public array $published = [];

    /** @var list<CommitMessage> */
    public array $messages = [];

    /** @var list<string> */
    public array $resolved = [];

    /** @var list<string> */
    public array $discarded = [];

    /** @var list<string> */
    public array $preserved = [];

    public ?string $prepareFailure = null;

    public ?string $preserveFailure = null;

    public bool $publishedToRemote = true;

    public ?string $publishFailure = null;

    public function __construct()
    {
    }

    #[Override]
    public function prepare(Workdir $workdir, string $path): Outcome
    {
        $this->prepared[] = $path;
        $this->preparedBranches[] = $workdir->branch()?->value();
        if ($this->prepareFailure !== null) {
            return Outcome::failed($this->prepareFailure);
        }

        return Outcome::succeeded('cloned');
    }

    #[Override]
    public function publish(Workdir $workdir, string $path, CommitMessage $message): Outcome
    {
        if ($this->publishFailure !== null) {
            return Outcome::failed($this->publishFailure);
        }

        $this->published[] = $path;
        $this->publishedBranches[] = $workdir->branch()?->value();
        $this->messages[] = $message;

        return Outcome::succeeded('pushed ' . $workdir->branch()->value());
    }

    #[Override]
    public function preserve(Workdir $workdir, string $path): Outcome
    {
        if ($this->preserveFailure !== null) {
            return Outcome::failed($this->preserveFailure);
        }
        $this->preserved[] = $path;

        return Outcome::succeeded('wip pushed ' . $workdir->branch()->value());
    }

    #[Override]
    public function isPublished(Workdir $workdir, string $path): bool
    {
        return $this->publishedToRemote;
    }

    #[Override]
    public function discard(Workdir $workdir, string $path): Outcome
    {
        $this->discarded[] = $path;

        return Outcome::succeeded('local changes discarded');
    }

    #[Override]
    public function sync(Workdir $workdir, string $path, BranchSyncStrategy $strategy): Outcome
    {
        $this->synced[] = $strategy->value;

        return Outcome::succeeded('work branch synced');
    }

    /** @var list<string> */
    public array $synced = [];

    #[Override]
    public function resolve(Workdir $workdir, string $path, ResolutionStrategy $strategy): Outcome
    {
        $this->resolved[] = $strategy->value;

        return Outcome::succeeded('resolved with ' . $strategy->value);
    }
}

final class RecordedPullRequests implements PullRequests
{
    /** @var list<string> */
    public array $opened = [];

    /** @var list<CommitMessage> */
    public array $openedMessages = [];

    public ?string $failure = null;

    /** @var list<string> */
    public array $commented = [];

    #[Override]
    public function open(Workdir $workdir, Issue $issue, CommitMessage $message): PullRequestResult
    {
        $this->opened[] = $issue->key()->value();
        $this->openedMessages[] = $message;

        return $this->failure === null
            ? PullRequestResult::opened('https://github.com/acme/app/pull/1')
            : PullRequestResult::failed($this->failure);
    }

    #[Override]
    public function merge(
        Workdir $workdir,
        int $number,
        string $method,
        ?string $commitTitle = null,
        ?string $commitMessage = null,
    ): MergeResult
    {
        return MergeResult::merged('merged');
    }

    #[Override]
    public function state(Workdir $workdir, string $url): PullRequestState
    {
        return new PullRequestState($url, 'open', true, 'CLEAN');
    }

    #[Override]
    public function deleteBranch(Workdir $workdir, string $branch): Outcome
    {
        return Outcome::succeeded('work branch deleted');
    }

    #[Override]
    public function comment(Workdir $workdir, int $number, string $body): Outcome
    {
        $this->commented[] = $body;

        return Outcome::succeeded('comment posted');
    }
}

final class RecordedExecutor implements AgentExecutor
{
    /** @var list<string> */
    public array $executions = [];

    /** @var list<AgentRunContext> */
    public array $contexts = [];

    /** @var list<string> */
    public array $prompts = [];

    /** @var list<Agent> */
    public array $agents = [];

    /** @var array<string, string>|null */
    public ?array $outcome = null;

    public ?string $failure = null;

    public ?UsageReport $usage = null;

    public bool $budgetReached = false;

    /** @var list<string> */
    public array $comments = [];

    public ?string $description = null;

    public ?string $internalWrite = null;

    #[Override]
    public function execute(Agent $agent, string $workdirPath, string $prompt, AgentRunContext $context): Outcome
    {
        $this->executions[] = $workdirPath;
        $this->contexts[] = $context;
        $this->prompts[] = $prompt;
        $this->agents[] = $agent;
        if ($this->internalWrite !== null) {
            mkdir(dirname($workdirPath . '/' . $this->internalWrite), 0775, true);
            file_put_contents($workdirPath . '/' . $this->internalWrite, 'internal');
        }

        if ($this->failure !== null) {
            return Outcome::failed($this->failure);
        }

        if ($this->budgetReached) {
            return Outcome::budgetReached('the run reached its cost budget', $this->usage);
        }

        if ($this->outcome !== null) {
            file_put_contents($context->outcomePath(), (string) json_encode($this->outcome));
        }
        foreach ($this->comments as $body) {
            file_put_contents($context->commentPath(), (string) json_encode(['body' => $body]) . "\n", FILE_APPEND);
        }
        if ($this->description !== null) {
            file_put_contents($context->descriptionPath(), (string) json_encode(['body' => $this->description]));
        }

        return Outcome::succeeded('changes pushed', $this->usage);
    }
}

final class WorkdirPathsForTest implements WorkdirPaths
{
    /** @var array<string, int> */
    public array $files = [];

    /** @var list<string> */
    public array $removed = [];

    #[Override]
    public function ensure(WorkspaceId $workspaceId, WorkdirId $workdirId): string
    {
        return $this->path($workspaceId, $workdirId);
    }

    #[Override]
    public function path(WorkspaceId $workspaceId, WorkdirId $workdirId): string
    {
        return 'var/workdirs/' . $workspaceId->value() . '/' . $workdirId->value();
    }

    #[Override]
    public function exists(WorkspaceId $workspaceId, WorkdirId $workdirId): bool
    {
        return array_key_exists($this->path($workspaceId, $workdirId), $this->files);
    }

    #[Override]
    public function size(WorkspaceId $workspaceId, WorkdirId $workdirId): int
    {
        return $this->files[$this->path($workspaceId, $workdirId)] ?? 0;
    }

    #[Override]
    public function removeWorkspace(WorkspaceId $workspaceId): void
    {
    }

    #[Override]
    public function remove(WorkspaceId $workspaceId, WorkdirId $workdirId): void
    {
        $path = $this->path($workspaceId, $workdirId);
        unset($this->files[$path]);
        $this->removed[] = $path;
    }

    #[Override]
    public function removeWithin(WorkspaceId $workspaceId, WorkdirId $workdirId, string $relative): void
    {
        $this->removed[] = $this->path($workspaceId, $workdirId) . '/' . $relative;
    }
}

final class StorageUsageForTest implements StorageUsage
{
    public int $bytes = 0;

    #[Override]
    public function usedBytes(WorkspaceId $workspaceId): int
    {
        return $this->bytes;
    }
}

final class PrefixTextStyler implements TextStyler
{
    #[Override]
    public function styleMany(array $texts, \App\Domain\Team\Agent $agent, ?\App\Domain\Team\Profile $profile): array
    {
        return array_map(static fn(string $text): string => 'STYLED: ' . $text, $texts);
    }
}
