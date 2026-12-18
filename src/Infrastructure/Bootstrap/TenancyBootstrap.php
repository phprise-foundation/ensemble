<?php

declare(strict_types=1);

namespace App\Infrastructure\Bootstrap;

use App\Application\Kanban\CreateBoard;
use App\Application\Kanban\CreateColumn;
use App\Application\Kanban\ArchiveIssue;
use App\Application\Kanban\ArchiveDeliveredTree;
use App\Application\Kanban\ArchiveWorkdirs;
use App\Application\Kanban\WorkspaceStorage;
use App\Application\Kanban\AttachRepository;
use App\Application\Kanban\CommentIssue;
use App\Application\Kanban\CreateFieldDefinition;
use App\Application\Kanban\CreateIssue;
use App\Application\Kanban\CreateStatus;
use App\Application\Kanban\CreateTransition;
use App\Application\Kanban\CreateIssueType;
use App\Application\Kanban\CreateWorkflow;
use App\Application\Kanban\BackfillIssueWorkdirs;
use App\Application\Kanban\ResolveWorkdirs;
use App\Application\Kanban\DeleteBoard;
use App\Application\Kanban\DeleteColumn;
use App\Application\Kanban\DeleteFieldDefinition;
use App\Application\Kanban\DeleteStatus;
use App\Application\Kanban\DeleteTransition;
use App\Application\Kanban\DeleteIssueType;
use App\Application\Kanban\DeleteWorkflow;
use App\Application\Kanban\ListBoards;
use App\Application\Kanban\ListColumns;
use App\Application\Kanban\ListFieldDefinitions;
use App\Application\Kanban\ListIssueComments;
use App\Application\Kanban\ListIssueEvents;
use App\Application\Kanban\ListIssues;
use App\Application\Kanban\ListStatuses;
use App\Application\Kanban\ListTransitions;
use App\Application\Kanban\ListIssueTypes;
use App\Application\Kanban\ListWorkflows;
use App\Application\Kanban\ReadConsoleFeed;
use App\Application\Kanban\ReadBoard;
use App\Application\Kanban\ReadColumn;
use App\Application\Kanban\ReorderColumns;
use App\Application\Kanban\MoveIssue;
use App\Application\Kanban\WipGuard;
use App\Application\Kanban\ReadFieldDefinition;
use App\Application\Kanban\ReadIssue;
use App\Application\Kanban\ReadIssueHierarchy;
use App\Application\Kanban\ReadStatus;
use App\Application\Kanban\ReadTransition;
use App\Application\Kanban\ReadIssueType;
use App\Application\Kanban\ReadWorkflow;
use App\Application\Kanban\UpdateBoard;
use App\Application\Kanban\UpdateColumn;
use App\Application\Kanban\UpdateFieldDefinition;
use App\Application\Kanban\UpdateIssue;
use App\Application\Kanban\UpdateStatus;
use App\Application\Kanban\UpdateTransition;
use App\Application\Kanban\UpdateIssueType;
use App\Application\Kanban\UpdateWorkflow;
use App\Application\Kanban\ValidateBoardFilters;
use App\Application\Kanban\ValidateColumnStatuses;
use App\Application\Kanban\ValidateFieldValues;
use App\Application\Security\AuthenticateUser;
use App\Application\Security\CredentialScopeGuard;
use App\Application\Security\CreateCredential;
use App\Application\Security\DeleteCredential;
use App\Application\Security\ImpersonateUser;
use App\Application\Security\ListCredentials;
use App\Application\Security\ReadCredential;
use App\Application\Security\RotateCredential;
use App\Application\Security\ReadCurrentUser;
use App\Application\Vcs\CreateRepository;
use App\Application\Vcs\DeleteRepository;
use App\Application\Vcs\ListRepositories;
use App\Application\Vcs\ProbeRepository;
use App\Application\Vcs\ReadRepository;
use App\Application\Vcs\UpdateRepository;
use App\Application\Team\CreateProfile;
use App\Application\Runner\ExecuteSweep;
use App\Application\Runner\ResolveWorkdirConflict;
use App\Application\Runner\SyncWorkBranch;
use App\Application\Runner\PromptComposer;
use App\Infrastructure\Runner\GitClient;
use App\Infrastructure\Runner\GitWorkdirVcs;
use App\Infrastructure\Runner\VarWorkdirPaths;
use App\Application\Runner\MergePullRequest;
use App\Application\Runner\RequestRun;
use App\Application\Runner\ResolveProfile;
use App\Application\Team\CreateAgent;
use App\Application\Team\DeleteAgent;
use App\Application\Team\ListAgents;
use App\Application\Team\ReadAgent;
use App\Application\Team\UpdateAgent;
use App\Application\Team\CreateRole;
use App\Application\Team\CreateTeam;
use App\Application\Team\DeleteProfile;
use App\Application\Team\DeleteRole;
use App\Application\Team\DeleteTeam;
use App\Application\Team\ListProfiles;
use App\Application\Team\ListRoles;
use App\Application\Team\ListTeams;
use App\Application\Team\ReadProfile;
use App\Application\Team\ReadRole;
use App\Application\Team\ReadTeam;
use App\Application\Team\UpdateProfile;
use App\Application\Team\UpdateRole;
use App\Application\Team\UpdateTeam;
use App\Application\Tenancy\AddWorkspaceMember;
use App\Application\Tenancy\AcceptInvitation;
use App\Application\Tenancy\AdjustTrialCredit;
use App\Application\Tenancy\CreateInvitation;
use App\Application\Tenancy\CreateWorkspace;
use App\Application\Tenancy\DeleteUser;
use App\Application\Tenancy\DeleteWorkspace;
use App\Application\Tenancy\ListWorkspaceMembers;
use App\Application\Tenancy\ListWorkspaces;
use App\Application\Tenancy\ProvisionWorkspace;
use App\Application\Tenancy\ReadInvitation;
use App\Application\Tenancy\ReadWorkspace;
use App\Application\Tenancy\RegisterUser;
use App\Application\Tenancy\RemoveWorkspaceMember;
use App\Application\Tenancy\UpdateUser;
use App\Application\Tenancy\UpdateWorkspace;
use App\Application\Tenancy\WorkspaceGuard;
use App\Application\WorkspaceChat\ListWorkspaceChatMessages;
use App\Application\WorkspaceChat\SendWorkspaceChatMessage;
use App\Infrastructure\Authentication\ArgonPasswordHasher;
use App\Infrastructure\Authentication\RandomTokenGenerator;
use App\Infrastructure\Model\YamlModelCatalog;
use App\Infrastructure\Workspace\YamlWorkspaceDefaults;
use App\Infrastructure\Persistence\Doctrine\DoctrineEntityManagerFactory;
use App\Infrastructure\Persistence\Doctrine\DoctrineWorkspacePurger;
use App\Infrastructure\Persistence\Doctrine\DoctrineUnitOfWork;
use App\Infrastructure\Persistence\Doctrine\Mapper\RunUsageRecordMapper;
use App\Infrastructure\Persistence\Doctrine\Repository\DoctrineRunUsageRepository;
use App\Infrastructure\Persistence\Doctrine\DoctrineIssueKeyGenerator;
use App\Infrastructure\Persistence\Doctrine\Mapper\BoardColumnRecordMapper;
use App\Infrastructure\Persistence\Doctrine\Mapper\BoardRecordMapper;
use App\Infrastructure\Persistence\Doctrine\Mapper\FieldDefinitionRecordMapper;
use App\Infrastructure\Persistence\Doctrine\Mapper\IssueCommentRecordMapper;
use App\Infrastructure\Persistence\Doctrine\Mapper\IssueEventRecordMapper;
use App\Infrastructure\Persistence\Doctrine\Mapper\IssueRecordMapper;
use App\Infrastructure\Persistence\Doctrine\Mapper\IssueTypeRecordMapper;
use App\Infrastructure\Persistence\Doctrine\Mapper\MembershipRecordMapper;
use App\Infrastructure\Persistence\Doctrine\Mapper\SessionRecordMapper;
use App\Infrastructure\Persistence\Doctrine\Mapper\InvitationRecordMapper;
use App\Infrastructure\Persistence\Doctrine\Mapper\CreditAdjustmentRecordMapper;
use App\Infrastructure\Persistence\Doctrine\Mapper\StatusRecordMapper;
use App\Infrastructure\Persistence\Doctrine\Mapper\TransitionRecordMapper;
use App\Infrastructure\Persistence\Doctrine\Mapper\UserRecordMapper;
use App\Infrastructure\Persistence\Doctrine\Mapper\WorkflowRecordMapper;
use App\Infrastructure\Persistence\Doctrine\Mapper\WorkspaceRecordMapper;
use App\Infrastructure\Persistence\Doctrine\Mapper\WorkspaceChatMessageRecordMapper;
use App\Infrastructure\Persistence\Doctrine\Mapper\ProfileRecordMapper;
use App\Infrastructure\Persistence\Doctrine\Mapper\RoleRecordMapper;
use App\Infrastructure\Persistence\Doctrine\Mapper\TeamRecordMapper;
use App\Infrastructure\Persistence\Doctrine\Mapper\CredentialAuditRecordMapper;
use App\Infrastructure\Persistence\Doctrine\Mapper\GitRepositoryRecordMapper;
use App\Infrastructure\Persistence\Doctrine\Mapper\ScopedCredentialRecordMapper;
use App\Infrastructure\Persistence\Doctrine\Mapper\WorkdirRecordMapper;
use App\Infrastructure\Persistence\Doctrine\Repository\DoctrineBoardColumnRepository;
use App\Infrastructure\Persistence\Doctrine\Repository\DoctrineBoardRepository;
use App\Infrastructure\Persistence\Doctrine\Repository\DoctrineFieldDefinitionRepository;
use App\Infrastructure\Persistence\Doctrine\Repository\DoctrineIssueCommentRepository;
use App\Infrastructure\Persistence\Doctrine\Repository\DoctrineWorkspaceChatMessageRepository;
use App\Infrastructure\Persistence\Doctrine\Repository\DoctrineIssueEventRepository;
use App\Infrastructure\Persistence\Doctrine\Repository\DoctrineIssueRepository;
use App\Infrastructure\Persistence\Doctrine\Repository\DoctrineInvitationRepository;
use App\Infrastructure\Persistence\Doctrine\Repository\DoctrineCreditAdjustments;
use App\Infrastructure\Persistence\Doctrine\Repository\DoctrineIssueTypeRepository;
use App\Infrastructure\Persistence\Doctrine\Repository\DoctrineMembershipRepository;
use App\Infrastructure\Persistence\Doctrine\Repository\DoctrineSessionRepository;
use App\Infrastructure\Persistence\Doctrine\Repository\DoctrineStatusRepository;
use App\Infrastructure\Persistence\Doctrine\Repository\DoctrineTransitionRepository;
use App\Infrastructure\Persistence\Doctrine\Repository\DoctrineUserRepository;
use App\Infrastructure\Persistence\Doctrine\Repository\DoctrineWorkflowRepository;
use App\Infrastructure\Persistence\Doctrine\Repository\DoctrineWorkspaceRepository;
use App\Infrastructure\Persistence\Doctrine\Repository\DoctrineProfileRepository;
use App\Infrastructure\Persistence\Doctrine\Repository\DoctrineRoleRepository;
use App\Infrastructure\Persistence\Doctrine\Repository\DoctrineAgentRepository;
use App\Infrastructure\Persistence\Doctrine\Repository\DoctrineRunRepository;
use App\Infrastructure\Persistence\Doctrine\Mapper\AgentRecordMapper;
use App\Infrastructure\Persistence\Doctrine\Mapper\RunRecordMapper;
use App\Infrastructure\Persistence\Doctrine\Repository\DoctrineTeamRepository;
use App\Infrastructure\Persistence\Doctrine\Repository\DoctrineCredentialAuditRepository;
use App\Infrastructure\Persistence\Doctrine\Repository\DoctrineGitRepositories;
use App\Infrastructure\Persistence\Doctrine\Repository\DoctrineScopedCredentialRepository;
use App\Infrastructure\Persistence\Doctrine\Repository\DoctrineWorkdirRepository;
use App\Infrastructure\Security\SodiumSecretCipher;
use App\Infrastructure\Vcs\GitHubPullRequests;
use App\Infrastructure\Vcs\StreamGitHubHttp;
use App\Interface\Http\JsonResponder;
use App\Interface\Http\ModelController;
use App\Interface\Http\ModelPresenter;
use App\Interface\Http\Kanban\ActivityController;
use App\Interface\Http\Kanban\BoardController;
use App\Interface\Http\Kanban\BoardPresenter;
use App\Interface\Http\Kanban\ColumnController;
use App\Interface\Http\Kanban\ConsoleFeedController;
use App\Interface\Http\Kanban\ColumnPresenter;
use App\Interface\Http\Kanban\FieldDefinitionController;
use App\Interface\Http\Kanban\FieldDefinitionPresenter;
use App\Interface\Http\Kanban\IssueCommentPresenter;
use App\Interface\Http\Kanban\IssueController;
use App\Interface\Http\Kanban\IssueEventPresenter;
use App\Interface\Http\Kanban\IssuePresenter;
use App\Interface\Http\Kanban\IssueTypeController;
use App\Interface\Http\Kanban\IssueTypePresenter;
use App\Interface\Http\Kanban\StatusController;
use App\Interface\Http\Kanban\RunController;
use App\Interface\Http\Kanban\SnapshotController;
use App\Application\Kanban\ReadSnapshot;
use App\Interface\Http\Kanban\RunPresenter;
use App\Interface\Http\Kanban\StatusPresenter;
use App\Interface\Http\Kanban\TransitionController;
use App\Interface\Http\Kanban\TransitionPresenter;
use App\Interface\Http\Kanban\WorkflowController;
use App\Interface\Http\Kanban\WorkflowPresenter;
use App\Interface\Http\Kanban\WorkdirPresenter;
use App\Interface\Http\Tenancy\MemberPresenter;
use App\Interface\Http\Tenancy\SessionController;
use App\Interface\Http\Tenancy\TenancyErrorResponder;
use App\Interface\Http\Tenancy\TenancyRouter;
use App\Interface\Http\Tenancy\UsageController;
use App\Interface\Http\Tenancy\WorkdirController;
use App\Interface\Http\Tenancy\AppUrl;
use App\Interface\Http\Tenancy\InvitationController;
use App\Interface\Http\Tenancy\InvitationPresenter;
use App\Interface\Http\Tenancy\TrialCreditController;
use App\Interface\Http\Tenancy\TrialCreditPresenter;
use App\Interface\Http\Tenancy\OpenApiController;
use App\Interface\Http\Tenancy\UserController;
use App\Interface\Http\Tenancy\UserPresenter;
use App\Interface\Http\Tenancy\WorkspaceController;
use App\Interface\Http\Tenancy\WorkspacePresenter;
use App\Interface\Http\Tenancy\WorkspaceChatController;
use App\Interface\Http\Tenancy\WorkspaceChatMessagePresenter;
use Doctrine\ORM\EntityManagerInterface;
use App\Interface\Http\Security\SecretController;
use App\Interface\Http\Security\SecretPresenter;
use App\Interface\Http\Team\ProfileController;
use App\Interface\Http\Team\ProfilePresenter;
use App\Interface\Http\Team\RoleController;
use App\Interface\Http\Team\AgentController;
use App\Interface\Http\Team\AgentPresenter;
use App\Interface\Http\Team\RolePresenter;
use App\Interface\Http\Team\TeamController;
use App\Interface\Http\Team\TeamPresenter;
use App\Interface\Http\Vcs\RepositoryController;
use App\Interface\Http\Vcs\RepositoryPresenter;

final readonly class TenancyBootstrap
{
    private EntityManagerInterface $entityManager;

    public function __construct(
        DoctrineEntityManagerFactory $entityManagers,
        private JsonResponder $responder,
    ) {
        $this->entityManager = $entityManagers->create();
    }

    public function clearEntityManager(): void
    {
        $this->entityManager->clear();
    }

    public function isEntityManagerOpen(): bool
    {
        return $this->entityManager->isOpen();
    }

    public function router(): TenancyRouter
    {
        $entityManager = $this->entityManager;
        $modelsPath = getenv('ENSEMBLE_MODELS_FILE');
        $modelsPath = $modelsPath === false || $modelsPath === '' ? dirname(__DIR__, 3) . '/config/models.yaml' : $modelsPath;
        $catalog = (new YamlModelCatalog($modelsPath))->load();
        $users = new DoctrineUserRepository($entityManager, new UserRecordMapper());
        $workspaces = new DoctrineWorkspaceRepository($entityManager, new WorkspaceRecordMapper());
        $memberships = new DoctrineMembershipRepository($entityManager, new MembershipRecordMapper());
        $sessions = new DoctrineSessionRepository($entityManager, new SessionRecordMapper());
        $hasher = new ArgonPasswordHasher();
        $tokens = new RandomTokenGenerator();
        $authenticate = new AuthenticateUser($users, $sessions, $hasher, $tokens);
        $impersonate = new ImpersonateUser($users, $sessions, $hasher, $tokens);
        $guard = new WorkspaceGuard($workspaces, $memberships);
        $currentUser = new ReadCurrentUser($sessions, $users);
        $userPresenter = new UserPresenter();
        $workspacePresenter = new WorkspacePresenter();
        $memberPresenter = new MemberPresenter($userPresenter);
        $workflows = new DoctrineWorkflowRepository($entityManager, new WorkflowRecordMapper());
        $issueTypes = new DoctrineIssueTypeRepository($entityManager, new IssueTypeRecordMapper());
        $fields = new DoctrineFieldDefinitionRepository($entityManager, new FieldDefinitionRecordMapper());
        $workflowPresenter = new WorkflowPresenter();
        $issueTypePresenter = new IssueTypePresenter();
        $fieldPresenter = new FieldDefinitionPresenter();
        $statuses = new DoctrineStatusRepository($entityManager, new StatusRecordMapper());
        $transitions = new DoctrineTransitionRepository($entityManager, new TransitionRecordMapper());
        $statusPresenter = new StatusPresenter();
        $transitionPresenter = new TransitionPresenter();
        $boards = new DoctrineBoardRepository($entityManager, new BoardRecordMapper());
        $boardColumns = new DoctrineBoardColumnRepository($entityManager, new BoardColumnRecordMapper());
        $validateBoardFilters = new ValidateBoardFilters($issueTypes, $statuses);
        $validateColumnStatuses = new ValidateColumnStatuses($statuses);
        $boardPresenter = new BoardPresenter();
        $columnPresenter = new ColumnPresenter();
        $issueRepository = new DoctrineIssueRepository($entityManager, new IssueRecordMapper());
        $issueComments = new DoctrineIssueCommentRepository($entityManager, new IssueCommentRecordMapper());
        $workspaceChatMessages = new DoctrineWorkspaceChatMessageRepository(
            $entityManager,
            new WorkspaceChatMessageRecordMapper(),
        );
        $issueEvents = new DoctrineIssueEventRepository($entityManager, new IssueEventRecordMapper());
        $issueKeys = new DoctrineIssueKeyGenerator($entityManager);
        $validateFieldValues = new ValidateFieldValues();
        $workspaceChatPresenter = new WorkspaceChatMessagePresenter();
        $issueCommentPresenter = new IssueCommentPresenter();
        $issueEventPresenter = new IssueEventPresenter();
        $teams = new DoctrineTeamRepository($entityManager, new TeamRecordMapper());
        $roles = new DoctrineRoleRepository($entityManager, new RoleRecordMapper());
        $agents = new DoctrineAgentRepository($entityManager, new AgentRecordMapper());
        $runs = new DoctrineRunRepository($entityManager, new RunRecordMapper());
        $workdirRoot = getenv('ENSEMBLE_WORKDIR_ROOT');
        $home = getenv('HOME');
        $workdirRoot = $workdirRoot === false || $workdirRoot === ''
            ? ($home === false || $home === '' ? '.' : $home) . '/.local/share/ensemble/workdirs'
            : $workdirRoot;
        $runHistoryPresenter = new RunPresenter();
        $profiles = new DoctrineProfileRepository($entityManager, new ProfileRecordMapper());
        $defaultsPath = getenv('ENSEMBLE_DEFAULTS_FILE');
        $defaultsPath = $defaultsPath === false || $defaultsPath === '' ? dirname(__DIR__, 3) . '/config/workspace-defaults.yaml' : $defaultsPath;
        $workspaceDefaults = new YamlWorkspaceDefaults(
            $defaultsPath,
            $catalog,
            $teams,
            $roles,
            $profiles,
            $agents,
            $workflows,
            $issueTypes,
            $statuses,
            $transitions,
            $boards,
            $boardColumns,
        );
        $unitOfWork = new DoctrineUnitOfWork($entityManager);
        $invitations = new DoctrineInvitationRepository($entityManager, new InvitationRecordMapper());
        $creditAdjustments = new DoctrineCreditAdjustments($entityManager, new CreditAdjustmentRecordMapper());
        $provisionWorkspace = new ProvisionWorkspace($workspaces, $memberships, $workspaceDefaults, $creditAdjustments);
        $runUsage = new DoctrineRunUsageRepository($entityManager, new RunUsageRecordMapper());
        $issuePresenter = new IssuePresenter($runUsage, new \App\Infrastructure\Persistence\Doctrine\Repository\DoctrineStageFailureRepository($entityManager));
        $teamPresenter = new TeamPresenter();
        $rolePresenter = new RolePresenter();
        $agentPresenter = new AgentPresenter();
        $profilePresenter = new ProfilePresenter();
        $gitRepositories = new DoctrineGitRepositories($entityManager, new GitRepositoryRecordMapper());
        $workspaceSecrets = new DoctrineScopedCredentialRepository($entityManager, new ScopedCredentialRecordMapper());
        $credentialAudits = new DoctrineCredentialAuditRepository($entityManager, new CredentialAuditRecordMapper());
        $credentialGuard = new CredentialScopeGuard($guard, $gitRepositories, $issueRepository);
        $workdirs = new DoctrineWorkdirRepository($entityManager, new WorkdirRecordMapper());
        $secretCipher = SodiumSecretCipher::fromEnvironment();
        $githubApiUrl = getenv('GITHUB_API_URL');
        $githubApiUrl = $githubApiUrl === false || $githubApiUrl === '' ? 'https://api.github.com' : $githubApiUrl;
        $secretPresenter = new SecretPresenter();
        $repositoryPresenter = new RepositoryPresenter();
        $workdirPresenter = new WorkdirPresenter();

        return new TenancyRouter(
            new SessionController(
                $authenticate,
                $impersonate,
                $currentUser,
                new UpdateUser($users),
                $sessions,
                new ListWorkspaces($workspaces, $memberships),
                $userPresenter,
                $workspacePresenter,
                $this->responder,
            ),
            new UserController(
                $currentUser,
                $guard,
                new RegisterUser($users, $hasher),
                new AddWorkspaceMember($guard, $users, $memberships),
                new DeleteUser($users, $memberships, $sessions, $guard),
                $users,
                $userPresenter,
                $this->responder,
            ),
            new WorkspaceController(
                $currentUser,
                $guard,
                $users,
                new DeleteWorkspace(new DoctrineWorkspacePurger($entityManager->getConnection()), new VarWorkdirPaths($workdirRoot), $guard),
                new ListWorkspaces($workspaces, $memberships),
                new CreateWorkspace($provisionWorkspace, $unitOfWork),
                new ReadWorkspace($guard),
                new UpdateWorkspace($workspaces, $guard),
                new ListWorkspaceMembers($guard, $memberships, $users),
                new AddWorkspaceMember($guard, $users, $memberships),
                new RemoveWorkspaceMember($guard, $memberships),
                $workspacePresenter,
                $memberPresenter,
                $this->responder,
            ),
            new WorkflowController(
                $currentUser,
                new ListWorkflows($workflows, $guard),
                new CreateWorkflow($workflows, $guard),
                new ReadWorkflow($workflows, $guard),
                new UpdateWorkflow($workflows, $guard),
                new DeleteWorkflow($workflows, $issueTypes, $guard),
                $workflowPresenter,
                $this->responder,
            ),
            new IssueTypeController(
                $currentUser,
                new ListIssueTypes($workflows, $issueTypes, $guard),
                new CreateIssueType($workflows, $issueTypes, $guard),
                new ReadIssueType($issueTypes, $guard),
                new UpdateIssueType($issueTypes, $guard),
                new DeleteIssueType($issueTypes, $fields, $guard),
                $issueTypePresenter,
                $this->responder,
            ),
            new FieldDefinitionController(
                $currentUser,
                new ListFieldDefinitions($issueTypes, $fields, $guard),
                new CreateFieldDefinition($issueTypes, $fields, $guard),
                new ReadFieldDefinition($fields, $guard),
                new UpdateFieldDefinition($fields, $guard),
                new DeleteFieldDefinition($fields, $guard),
                $fieldPresenter,
                $this->responder,
            ),
            new StatusController(
                $currentUser,
                new ListStatuses($workflows, $statuses, $guard),
                new CreateStatus($workflows, $statuses, $roles, $issueTypes, $guard),
                new ReadStatus($statuses, $guard),
                new UpdateStatus($statuses, $roles, $issueTypes, $guard),
                new DeleteStatus($statuses, $transitions, $guard),
                $statusPresenter,
                $this->responder,
            ),
            new TransitionController(
                $currentUser,
                new ListTransitions($workflows, $transitions, $guard),
                new CreateTransition($workflows, $statuses, $transitions, $guard),
                new ReadTransition($transitions, $guard),
                new UpdateTransition($transitions, $statuses, $guard),
                new DeleteTransition($transitions, $guard),
                $transitionPresenter,
                $this->responder,
            ),
            new BoardController(
                $currentUser,
                new ListBoards($boards, $guard),
                new CreateBoard($workflows, $boards, $validateBoardFilters, $validateColumnStatuses, $guard),
                new ReadBoard($boards, $guard),
                new UpdateBoard($boards, $validateBoardFilters, $validateColumnStatuses, $guard),
                new DeleteBoard($boards, $boardColumns, $guard),
                new ListColumns($boards, $boardColumns, $guard),
                $boardPresenter,
                $columnPresenter,
                $this->responder,
            ),
            new ColumnController(
                $currentUser,
                new ListColumns($boards, $boardColumns, $guard),
                new CreateColumn($boards, $boardColumns, $validateColumnStatuses, $guard),
                new ReadColumn($boardColumns, $guard),
                new UpdateColumn($boards, $boardColumns, $validateColumnStatuses, $guard),
                new DeleteColumn($boardColumns, $guard),
                new ReorderColumns($boards, $boardColumns, $guard),
                $columnPresenter,
                $this->responder,
            ),
            new IssueController(
                $currentUser,
                new ReadWorkspace($guard),
                new ListIssues($issueRepository, $boards, $boardColumns, $guard),
                new CreateIssue($issueRepository, $issueTypes, $statuses, $fields, $issueEvents, $issueKeys, $workdirs, $gitRepositories, $validateFieldValues, $guard),
                new ReadIssue($issueRepository, $guard),
                new ReadIssueHierarchy($issueRepository),
                new UpdateIssue($issueRepository, $issueTypes, $fields, $validateFieldValues, $issueEvents, $agents, $guard),
                new MoveIssue($issueRepository, $issueTypes, $statuses, $transitions, $issueEvents, $guard, new WipGuard($issueRepository, $statuses, $workflows), new ArchiveDeliveredTree($issueRepository, $statuses)),
                new CommentIssue($issueRepository, $issueComments, $issueEvents, $guard),
                new ListIssueComments($issueRepository, $issueComments, $guard),
                new ListIssueEvents($issueRepository, $issueEvents, $guard),
                new AttachRepository($issueRepository, $workdirs, $gitRepositories, $issueTypes, $guard),
                new ResolveWorkdirs($workdirs, $guard),
                $issuePresenter,
                $workdirPresenter,
                $issueCommentPresenter,
                $issueEventPresenter,
                new MergePullRequest(
                    new ReadIssue($issueRepository, $guard),
                    $runs,
                    $workdirs,
                    $issueTypes,
                    $statuses,
                    new MoveIssue($issueRepository, $issueTypes, $statuses, $transitions, $issueEvents, $guard, new WipGuard($issueRepository, $statuses, $workflows), new ArchiveDeliveredTree($issueRepository, $statuses)),
                    new CommentIssue($issueRepository, $issueComments, $issueEvents, $guard),
                    new GitHubPullRequests(
                        $gitRepositories,
                        $workspaceSecrets,
                        $secretCipher,
                        new StreamGitHubHttp(),
                        $githubApiUrl,
                    ),
                    $agents,
                    $guard,
                ),
                new ArchiveIssue($issueRepository, $guard),
                $this->responder,
            ),
            new TeamController(
                $currentUser,
                new ListTeams($teams, $guard),
                new CreateTeam($teams, $guard),
                new ReadTeam($teams, $guard),
                new UpdateTeam($teams, $guard),
                new DeleteTeam($teams, $roles, $profiles, $guard),
                $teamPresenter,
                $this->responder,
            ),
            new RoleController(
                $currentUser,
                new ListRoles($teams, $roles, $guard),
                new CreateRole($teams, $roles, $guard),
                new ReadRole($roles, $guard),
                new UpdateRole($roles, $guard),
                new DeleteRole($roles, $guard),
                $rolePresenter,
                $this->responder,
            ),
            new ProfileController(
                $currentUser,
                new ListProfiles($teams, $profiles, $guard),
                new CreateProfile($teams, $profiles, $guard),
                new ReadProfile($profiles, $guard),
                new UpdateProfile($profiles, $guard),
                new DeleteProfile($profiles, $guard),
                $profilePresenter,
                $this->responder,
            ),
            new ActivityController(
                $currentUser,
                $guard,
                $issueRepository,
                $agents,
                $runs,
                $this->responder,
            ),
            new AgentController(
                $currentUser,
                new ListAgents($agents, $guard),
                new CreateAgent($teams, $agents, $roles, $profiles, $guard, $catalog),
                new ReadAgent($agents, $guard),
                new UpdateAgent($agents, $teams, $roles, $profiles, $guard, $catalog),
                new DeleteAgent($agents, $guard),
                $catalog,
                $agentPresenter,
                $this->responder,
            ),
            new RunController(
                $currentUser,
                new ReadIssue($issueRepository, $guard),
                $runs,
                $runHistoryPresenter,
                $this->responder,
                new ResolveWorkdirConflict(
                    $issueRepository,
                    $workdirs,
                    new VarWorkdirPaths($workdirRoot),
                    new GitWorkdirVcs(
                        new GitClient(),
                        $gitRepositories,
                        $workspaceSecrets,
                        $secretCipher,
                    ),
                    $guard,
                ),
                new SyncWorkBranch(
                    $issueRepository,
                    $workdirs,
                    new VarWorkdirPaths($workdirRoot),
                    new GitWorkdirVcs(
                        new GitClient(),
                        $gitRepositories,
                        $workspaceSecrets,
                        $secretCipher,
                    ),
                    $guard,
                ),
                $workdirPresenter,
                new RequestRun(
                    new ReadIssue($issueRepository, $guard),
                    $runs,
                ),
            ),
            new SnapshotController(
                $currentUser,
                new ReadSnapshot(
                    $workspaces,
                    $workflows,
                    $issueTypes,
                    $statuses,
                    $transitions,
                    $boards,
                    $boardColumns,
                    $issueRepository,
                    $fields,
                    $workdirs,
                    $teams,
                    $roles,
                    $agents,
                    $profiles,
                    $gitRepositories,
                    $guard,
                ),
                new AgentPresenter(),
                new ProfilePresenter(),
                new RolePresenter(),
                new TeamPresenter(),
                new WorkspacePresenter(),
                new RepositoryPresenter(),
                $catalog,
                $issuePresenter,
                $this->responder,
            ),
            new ModelController(
                $currentUser,
                $catalog,
                new ModelPresenter(),
                $this->responder,
            ),
            new SecretController(
                $currentUser,
                new ListCredentials($workspaceSecrets, $credentialGuard),
                new CreateCredential($workspaceSecrets, $credentialAudits, $secretCipher, $credentialGuard, $unitOfWork),
                new ReadCredential($workspaceSecrets, $credentialGuard),
                new RotateCredential($workspaceSecrets, $credentialAudits, $secretCipher, $credentialGuard, $unitOfWork),
                new DeleteCredential($workspaceSecrets, $credentialAudits, $gitRepositories, $credentialGuard, $unitOfWork),
                $secretPresenter,
                $this->responder,
            ),
            new RepositoryController(
                $currentUser,
                new ListRepositories($gitRepositories, $guard),
                new CreateRepository($gitRepositories, $workspaceSecrets, $credentialAudits, $secretCipher, $workspaces, $guard, $unitOfWork),
                new ReadRepository($gitRepositories, $guard),
                new UpdateRepository($gitRepositories, $workspaceSecrets, $guard),
                new DeleteRepository($gitRepositories, $workspaceSecrets, $unitOfWork, $guard),
                new ProbeRepository($workspaceSecrets, $secretCipher, new GitClient(), $guard),
                new ListCredentials($workspaceSecrets, $credentialGuard),
                $repositoryPresenter,
                $secretPresenter,
                $this->responder,
            ),
            new WorkdirController(
                $currentUser,
                $guard,
                new ArchiveWorkdirs(
                    $workdirs,
                    $issueRepository,
                    $runs,
                    $statuses,
                    new GitWorkdirVcs(
                        new GitClient(),
                        $gitRepositories,
                        $workspaceSecrets,
                        $secretCipher,
                    ),
                    new VarWorkdirPaths($workdirRoot),
                ),
                $this->responder,
            ),
            new TenancyErrorResponder($this->responder),
            $this->responder,
            new UsageController(
                $currentUser,
                $workspaces,
                $guard,
                $runUsage,
                new WorkspaceStorage($workdirs, new VarWorkdirPaths($workdirRoot)),
                $this->responder,
            ),
            new ConsoleFeedController(
                $currentUser,
                new ReadConsoleFeed($issueComments, $guard),
                $issueCommentPresenter,
                $this->responder,
            ),
            new InvitationController(
                $currentUser,
                new CreateInvitation($guard, $invitations, new RandomTokenGenerator()),
                new ReadInvitation($invitations),
                new AcceptInvitation(
                    $invitations,
                    new RegisterUser($users, $hasher),
                    $provisionWorkspace,
                    $unitOfWork,
                ),
                $authenticate,
                new AppUrl(),
                new InvitationPresenter(),
                $userPresenter,
                $workspacePresenter,
                $this->responder,
            ),
            new TrialCreditController(
                $currentUser,
                new AdjustTrialCredit($guard, $workspaces, $creditAdjustments, $unitOfWork),
                new TrialCreditPresenter($workspacePresenter),
                $this->responder,
            ),
            new OpenApiController($currentUser, $guard, $this->responder),
            new WorkspaceChatController(
                $currentUser,
                new ListWorkspaceChatMessages($workspaceChatMessages, $guard),
                new SendWorkspaceChatMessage($workspaceChatMessages, $guard),
                $workspaceChatPresenter,
                $this->responder,
            ),
        );
    }
}
