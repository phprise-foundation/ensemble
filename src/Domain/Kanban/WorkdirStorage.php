<?php

declare(strict_types=1);

namespace App\Domain\Kanban;

enum WorkdirStorage: string
{
    case Hot = 'hot';
    case Archived = 'archived';
}
