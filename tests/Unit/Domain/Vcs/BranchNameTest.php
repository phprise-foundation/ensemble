<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Vcs;

use App\Domain\Kanban\IssueKey;
use App\Domain\Kanban\Issue;
use App\Domain\Kanban\IssueId;
use App\Domain\Kanban\IssueType;
use App\Domain\Kanban\IssueTypeColor;
use App\Domain\Kanban\IssueTypeId;
use App\Domain\Kanban\Level;
use App\Domain\Kanban\Slug;
use App\Domain\Kanban\StatusId;
use App\Domain\Kanban\WorkflowId;
use App\Domain\Tenancy\WorkspaceId;
use App\Domain\Vcs\BranchName;
use App\Domain\Vcs\PrivacyMode;
use PHPUnit\Framework\TestCase;

final class BranchNameTest extends TestCase
{
    public function testBuildsAConventionalBranchFromTheIssueTypeAndTransliteratedSummary(): void
    {
        $type = new IssueType(
            IssueTypeId::generate(),
            WorkspaceId::generate(),
            WorkflowId::generate(),
            new Slug('task'),
            'Task',
            new Level(1),
            new IssueTypeColor('#57d9a3'),
        );

        $branch = BranchName::forValues(new IssueKey('KAN-19'), 'Novo teste de integração 4', $type);

        self::assertSame('feat/KAN-19-novo-teste-de-integracao-4', $branch->value());
    }

    public function testMapsBugTypesToFix(): void
    {
        $type = new IssueType(
            IssueTypeId::generate(),
            WorkspaceId::generate(),
            WorkflowId::generate(),
            new Slug('bug'),
            'Bug',
            new Level(1),
            new IssueTypeColor('#57d9a3'),
        );

        self::assertSame('fix/KAN-20-quebrou-o-login', BranchName::forValues(new IssueKey('KAN-20'), 'Quebrou o login', $type)->value());
    }

    public function testBuildsAnonymousBranchWithoutIssueKeyOrInternalIdentity(): void
    {
        $type = new IssueType(
            IssueTypeId::generate(),
            WorkspaceId::generate(),
            WorkflowId::generate(),
            new Slug('task'),
            'Task',
            new Level(1),
            new IssueTypeColor('#57d9a3'),
        );
        $issue = new Issue(
            IssueId::generate(),
            new IssueKey('KAN-19'),
            WorkspaceId::generate(),
            $type->id(),
            StatusId::generate(),
            'Novo teste de integração',
            'Internal details.',
            'admin',
        );

        $branch = BranchName::forIssueInMode($issue, $type, PrivacyMode::Anonymous);

        self::assertSame('feat/novo-teste-de-integracao', $branch->value());
        foreach (['KAN-19', 'Kaio', 'Coder', 'Ensemble', 'agent'] as $forbidden) {
            self::assertStringNotContainsString($forbidden, $branch->value());
        }
    }
}
