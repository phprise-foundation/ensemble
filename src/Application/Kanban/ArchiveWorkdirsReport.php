<?php

declare(strict_types=1);

namespace App\Application\Kanban;

/** @psalm-api */
final readonly class ArchiveWorkdirsReport
{
    public function __construct(
        public int $archived,
        public int $skipped,
        public int $failed,
        public int $freedBytes,
    ) {
    }
}
