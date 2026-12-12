<?php

declare(strict_types=1);

namespace App\Domain\Tenancy;

enum CreditAdjustmentKind: string
{
    case TrialGrant = 'trial_grant';
    case TrialAdd = 'trial_add';
    case TrialRemove = 'trial_remove';
}
