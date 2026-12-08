<?php

declare(strict_types=1);

namespace App\Domain\Tenancy;

enum WorkspacePlan: string
{
    case Trial = 'trial';

    case Paid = 'paid';

    public function storageBytes(): int
    {
        return match ($this) {
            self::Trial => PlanLimits::STORAGE_BYTES_PER_WORKSPACE,
            self::Paid => PlanLimits::PAID_STORAGE_BYTES_PER_WORKSPACE,
        };
    }

    public function sourcesPerWorkspace(): int
    {
        return match ($this) {
            self::Trial => PlanLimits::TRIAL_SOURCES_PER_WORKSPACE,
            self::Paid => PlanLimits::SOURCES_PER_WORKSPACE,
        };
    }

    public function workspacesPerUser(): int
    {
        return match ($this) {
            self::Trial => PlanLimits::TRIAL_WORKSPACES_PER_USER,
            self::Paid => PlanLimits::WORKSPACES_PER_USER,
        };
    }
}
