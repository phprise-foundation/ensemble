<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Mapper;

use App\Domain\Tenancy\CreditAdjustment;
use App\Domain\Tenancy\CreditAdjustmentId;
use App\Domain\Tenancy\CreditAdjustmentKind;
use App\Domain\Tenancy\UserId;
use App\Domain\Tenancy\WorkspaceId;
use App\Infrastructure\Persistence\Doctrine\Entity\CreditAdjustmentRecord;

final class CreditAdjustmentRecordMapper
{
    public function newRecord(CreditAdjustment $adjustment): CreditAdjustmentRecord
    {
        return new CreditAdjustmentRecord(
            $adjustment->id()->value(),
            $adjustment->workspaceId()->value(),
            $adjustment->actorId()->value(),
            $adjustment->kind()->value,
            $adjustment->amountMicros(),
            $adjustment->reason(),
            $adjustment->bonusMicrosAfter(),
            $adjustment->bonusConsumedMicrosAfter(),
            $adjustment->bonusExpiresAtAfter(),
            $adjustment->createdAt(),
        );
    }

    public function toDomain(CreditAdjustmentRecord $record): CreditAdjustment
    {
        return new CreditAdjustment(
            new CreditAdjustmentId($record->id()),
            new WorkspaceId($record->workspaceId()),
            new UserId($record->actorId()),
            CreditAdjustmentKind::from($record->kind()),
            $record->amountMicros(),
            $record->reason(),
            $record->bonusMicrosAfter(),
            $record->bonusConsumedMicrosAfter(),
            $record->bonusExpiresAtAfter(),
            $record->createdAt(),
        );
    }
}
