<?php

declare(strict_types=1);

namespace App\Infrastructure\Runner;

use App\Domain\Kanban\WorkdirId;
use App\Domain\Runner\WorkdirPaths;
use App\Domain\Tenancy\WorkspaceId;
use Override;

final readonly class VarWorkdirPaths implements WorkdirPaths
{
    public function __construct(private string $root)
    {
    }

    #[Override]
    public function ensure(WorkspaceId $workspaceId, WorkdirId $workdirId): string
    {
        $path = $this->path($workspaceId, $workdirId);
        if (!is_dir($path)) {
            @mkdir($path, 0775, true);
        }

        return $path;
    }

    #[Override]
    public function path(WorkspaceId $workspaceId, WorkdirId $workdirId): string
    {
        return rtrim($this->root, '/') . '/' . $workspaceId->value() . '/' . $workdirId->value();
    }

    #[Override]
    public function remove(WorkspaceId $workspaceId, WorkdirId $workdirId): void
    {
        $this->removeDirectory($this->path($workspaceId, $workdirId));
    }

    #[Override]
    public function removeWithin(WorkspaceId $workspaceId, WorkdirId $workdirId, string $relative): void
    {
        $this->removeDirectory($this->path($workspaceId, $workdirId) . '/' . trim($relative, '/'));
    }

    #[Override]
    public function removeWorkspace(WorkspaceId $workspaceId): void
    {
        $this->removeDirectory(rtrim($this->root, '/') . '/' . $workspaceId->value());
    }

    private function removeDirectory(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        /** @var \SplFileInfo $item */
        foreach ($items as $item) {
            if ($item->isDir()) {
                @rmdir($item->getPathname());
                continue;
            }
            @unlink($item->getPathname());
        }
        @rmdir($path);
    }

    #[Override]
    public function size(WorkspaceId $workspaceId, WorkdirId $workdirId): int
    {
        $path = $this->path($workspaceId, $workdirId);
        if (!is_dir($path)) {
            return 0;
        }
        $bytes = 0;
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
        );
        /** @var \SplFileInfo $item */
        foreach ($items as $item) {
            if ($item->isFile()) {
                $bytes += (int) $item->getSize();
            }
        }

        return $bytes;
    }

    #[Override]
    public function exists(WorkspaceId $workspaceId, WorkdirId $workdirId): bool
    {
        return is_dir($this->path($workspaceId, $workdirId));
    }
}
