<?php

declare(strict_types=1);

namespace App\Domain\Tenancy;

final class PlanLimits
{
    public const MEMBERS_PER_WORKSPACE = 5;
    public const WORKSPACES_PER_USER = 5;

    public const TRIAL_WORKSPACES_PER_USER = 1;
    public const TRIAL_BONUS_MICROS = 5_000_000;
    public const TRIAL_BONUS_DAYS = 30;
    public const INVITATION_HOURS = 24;
    public const MAX_INVITATION_HOURS = 168;
    public const BOARDS_PER_WORKSPACE = 3;
    public const WORKFLOWS_PER_WORKSPACE = 5;
    public const ISSUE_TYPES_PER_WORKFLOW = 5;
    public const STATUSES_PER_WORKFLOW = 10;
    public const TRANSITIONS_PER_WORKFLOW = 20;
    public const TEAMS_PER_WORKSPACE = 3;
    public const AGENTS_PER_TEAM = 10;
    public const ROLES_PER_TEAM = 10;
    public const PROFILES_PER_TEAM = 10;
    public const SOURCES_PER_WORKSPACE = 10;

    public const TRIAL_SOURCES_PER_WORKSPACE = 1;
    public const SECRETS_PER_WORKSPACE = 100;
    public const STORAGE_BYTES_PER_WORKSPACE = 536870912;

    public const PAID_STORAGE_BYTES_PER_WORKSPACE = 2147483648;

    public const STORAGE_BYTES_DURING_RUN = 4294967296;
}
