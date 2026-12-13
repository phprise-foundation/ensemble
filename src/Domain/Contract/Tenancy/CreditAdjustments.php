<?php

declare(strict_types=1);

namespace App\Domain\Contract\Tenancy;

use App\Domain\Tenancy\CreditAdjustment;

interface CreditAdjustments
{
    public function add(CreditAdjustment $adjustment): void;
}
