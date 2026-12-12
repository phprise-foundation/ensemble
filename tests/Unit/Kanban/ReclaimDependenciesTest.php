<?php

declare(strict_types=1);

namespace App\Tests\Unit\Kanban;

use App\Application\Kanban\ReclaimDependencies;
use App\Domain\Contract\Kanban\IssueRepository;
use App\Domain\Contract\Kanban\WorkdirRepository;
use App\Domain\Contract\Runner\RunRepository;
use App\Domain\Kanban\Issue;
use App\Domain\Kanban\IssueId;
use App\Domain\Kanban\IssueKey;
use App\Domain\Kanban\IssueTypeId;
use App\Domain\Kanban\StatusId;
use App\Domain\Kanban\Workdir;
use App\Domain\Kanban\WorkdirId;
use App\Domain\Kanban\WorkdirKind;
use App\Domain\Runner\Run;
use App\Domain\Runner\RunId;
use App\Domain\Team\AgentId;
use App\Domain\Tenancy\WorkspaceId;
use App\Domain\Vcs\GitRepositoryId;
use App\Infrastructure\Runner\VarWorkdirPaths;
use PHPUnit\Framework\TestCase;

final class ReclaimDependenciesTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/ensemble-reclaim-' . bin2hex(random_bytes(6));
        mkdir($this->root, 0775, true);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->root);
    }

    public function testRemovesDependencyDirectoriesAndKeepsSources(): void
    {
        $workspace = WorkspaceId::generate();
        $workdir = $this->workdir($workspace, 'a');
        $paths = new VarWorkdirPaths($this->root);
        $base = $paths->ensure($workspace, $workdir->id());
        $this->write($base . '/vendor/pkg/file.php');
        $this->write($base . '/node_modules/pkg/index.js');
        $this->write($base . '/frontend/node_modules/pkg/index.js');
        $this->write($base . '/src/main.php');

        $removed = $this->service([$workdir], $paths)->execute($workspace);

        self::assertSame(3, $removed);
        self::assertDirectoryDoesNotExist($base . '/vendor');
        self::assertDirectoryDoesNotExist($base . '/node_modules');
        self::assertDirectoryDoesNotExist($base . '/frontend/node_modules');
        self::assertFileExists($base . '/src/main.php');
    }

    public function testProtectsOnlyTheWorkdirWithAnActiveRun(): void
    {
        $workspace = WorkspaceId::generate();
        $active = $this->workdir($workspace, 'b');
        $idle = $this->workdir($workspace, 'c');
        $paths = new VarWorkdirPaths($this->root);
        $this->write($paths->ensure($workspace, $active->id()) . '/vendor/pkg/file.php');
        $idleBase = $paths->ensure($workspace, $idle->id());
        $this->write($idleBase . '/vendor/pkg/file.php');

        $issueId = IssueId::generate();
        $issue = new Issue(
            $issueId,
            new IssueKey('KAN-1'),
            $workspace,
            IssueTypeId::generate(),
            StatusId::generate(),
            'Active',
            '',
            'admin',
            workdirId: $active->id(),
        );
        $run = new Run(RunId::generate(), $workspace, AgentId::generate(), $issueId);

        $removed = $this->service([$active, $idle], $paths, [$run], $issue)->execute($workspace);

        self::assertSame(1, $removed);
        self::assertDirectoryExists($paths->path($workspace, $active->id()) . '/vendor');
        self::assertDirectoryDoesNotExist($idleBase . '/vendor');
    }

    /** @param list<Workdir> $workdirs @param list<Run> $active */
    private function service(array $workdirs, VarWorkdirPaths $paths, array $active = [], ?Issue $issue = null): ReclaimDependencies
    {
        $repository = $this->createStub(WorkdirRepository::class);
        $repository->method('forWorkspace')->willReturn($workdirs);
        $issues = $this->createStub(IssueRepository::class);
        $issues->method('findById')->willReturn($issue);
        $runs = $this->createStub(RunRepository::class);
        $runs->method('activeForWorkspace')->willReturn($active);

        return new ReclaimDependencies($repository, $issues, $runs, $paths);
    }

    private function workdir(WorkspaceId $workspace, string $seed): Workdir
    {
        return new Workdir(
            WorkdirId::generate(),
            $workspace,
            IssueId::generate(),
            WorkdirKind::Repository,
            new GitRepositoryId(str_repeat($seed, 32)),
            'feat/KAN-1-demo',
        );
    }

    private function write(string $path): void
    {
        $directory = dirname($path);
        if (! is_dir($directory)) {
            mkdir($directory, 0775, true);
        }
        file_put_contents($path, 'data');
    }

    private function removeDirectory(string $path): void
    {
        if (! is_dir($path)) {
            return;
        }
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        /** @var \SplFileInfo $item */
        foreach ($items as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($path);
    }
}
