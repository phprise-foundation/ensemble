<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application\Runner;

use App\Application\Runner\MergePullRequest;
use App\Domain\Vcs\PullRequestState;
use App\Domain\Kanban\Issue;
use App\Domain\Kanban\IssueId;
use App\Domain\Kanban\IssueKey;
use App\Domain\Kanban\IssueTypeId;
use App\Domain\Kanban\StatusId;
use App\Domain\Kanban\Workdir;
use App\Domain\Kanban\WorkdirId;
use App\Domain\Kanban\WorkdirKind;
use App\Domain\Tenancy\WorkspaceId;
use App\Domain\Vcs\GitRepositoryId;
use App\Domain\Vcs\MergeResult;
use App\Domain\Vcs\PrivacyMode;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

final class MergePullRequestTest extends TestCase
{
    public function testBuildsTheMergeCommitTitleWithTheAgentAndConventionalType(): void
    {
        $issue = new Issue(
            IssueId::generate(),
            new IssueKey('KAN-19'),
            WorkspaceId::generate(),
            IssueTypeId::generate(),
            StatusId::generate(),
            'Novo teste de integração',
            '',
            'admin',
        );

        $reflection = new ReflectionClass(MergePullRequest::class);
        $merge = $reflection->newInstanceWithoutConstructor();
        $method = $reflection->getMethod('mergeTitle');
        $title = $method->invoke(
            $merge,
            $this->workdir(PrivacyMode::Default, 'feat/KAN-19-novo-teste-de-integracao'),
            $issue,
            'Kaio',
            'feat/KAN-19-novo-teste-de-integracao',
            7,
        );

        self::assertSame('feat(Kaio/KAN-19): Novo teste de integração (#7)', $title);
    }

    public function testBuildsAnAnonymousMergeTitleWithoutInternalIdentity(): void
    {
        $issue = new Issue(
            IssueId::generate(),
            new IssueKey('KAN-19'),
            WorkspaceId::generate(),
            IssueTypeId::generate(),
            StatusId::generate(),
            'Novo teste de integração',
            'Detalhes internos do processo.',
            'admin',
        );

        $reflection = new ReflectionClass(MergePullRequest::class);
        $merge = $reflection->newInstanceWithoutConstructor();
        $method = $reflection->getMethod('mergeTitle');
        $title = $method->invoke(
            $merge,
            $this->workdir(PrivacyMode::Anonymous, 'feat/novo-teste-de-integracao'),
            $issue,
            'Kaio',
            'feat/novo-teste-de-integracao',
            7,
        );

        self::assertSame('feat: Novo teste de integração', $title);
        foreach (['KAN-19', 'Kaio', 'Coder', 'Ensemble', '(#7)'] as $forbidden) {
            self::assertStringNotContainsString($forbidden, $title);
        }
    }

    private function workdir(PrivacyMode $mode, string $branch): Workdir
    {
        return new Workdir(
            WorkdirId::generate(),
            WorkspaceId::generate(),
            IssueId::generate(),
            WorkdirKind::Repository,
            GitRepositoryId::generate(),
            branch: $branch,
            privacyMode: $mode,
        );
    }

    public function testExplainsAProvider405AsMergeConflictsWithThePullRequestUrl(): void
    {
        $reflection = new ReflectionClass(MergePullRequest::class);
        $merge = $reflection->newInstanceWithoutConstructor();
        $method = $reflection->getMethod('mergeFailure');

        $message = $method->invoke(
            $merge,
            MergeResult::failed('GitHub rejected the merge (405): Pull Request is not mergeable'),
            'https://github.com/acme/app/pull/2',
        );

        self::assertStringContainsString('conflicts with the base branch', $message);
        self::assertStringContainsString('https://github.com/acme/app/pull/2', $message);
    }

    public function testExplainsMergeConflictsBeforeCallingGithub(): void
    {
        $reflection = new ReflectionClass(MergePullRequest::class);
        $merge = $reflection->newInstanceWithoutConstructor();
        $method = $reflection->getMethod('stateFailure');

        $message = $method->invoke(
            $merge,
            new PullRequestState('https://github.com/acme/app/pull/2', 'open', false, 'DIRTY'),
            'https://github.com/acme/app/pull/2',
        );

        self::assertStringContainsString('conflicts with the base branch', $message);
        self::assertStringContainsString('https://github.com/acme/app/pull/2', $message);
    }

    public function testLegacyAgentBranchesFallBackToFeat(): void
    {
        $issue = new Issue(
            IssueId::generate(),
            new IssueKey('KAN-20'),
            WorkspaceId::generate(),
            IssueTypeId::generate(),
            StatusId::generate(),
            'Ship it',
            '',
            'admin',
        );

        $reflection = new ReflectionClass(MergePullRequest::class);
        $merge = $reflection->newInstanceWithoutConstructor();
        $method = $reflection->getMethod('mergeTitle');
        self::assertSame(
            'feat(Kaio/KAN-20): Ship it (#8)',
            $method->invoke(
                $merge,
                $this->workdir(PrivacyMode::Default, 'agent/KAN-20'),
                $issue,
                'Kaio',
                'agent/KAN-20',
                8,
            ),
        );
    }
}
