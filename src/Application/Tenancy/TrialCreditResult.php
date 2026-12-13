<?php

declare(strict_types=1);

namespace App\Application\Tenancy;

use App\Domain\Tenancy\CreditAdjustment;
use App\Domain\Tenancy\Workspace;

final readonly class TrialCreditResult
{
    public function __construct(
        private Workspace $workspace,
        private CreditAdjustment $adjustment,
    ) {
    }

    public function workspace(): Workspace
    {
        return $this->workspace;
    }

    public function adjustment(): CreditAdjustment
    {
        return $this->adjustment;
    }
}
