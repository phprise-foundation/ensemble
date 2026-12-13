<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Mapper;

use App\Domain\Tenancy\Invitation;
use App\Domain\Tenancy\InvitationId;
use App\Domain\Tenancy\InvitationTokenHash;
use App\Domain\Tenancy\UserId;
use App\Domain\Tenancy\WorkspaceId;
use App\Infrastructure\Persistence\Doctrine\Entity\InvitationRecord;

final class InvitationRecordMapper
{
    public function toDomain(InvitationRecord $record): Invitation
    {
        $workspaceId = $record->workspaceId();
        $userId = $record->userId();

        return new Invitation(
            new InvitationId($record->id()),
            new InvitationTokenHash($record->tokenHash()),
            $record->creditMicros(),
            $record->expiresAt(),
            $record->createdAt(),
            $record->consumedAt(),
            $workspaceId === null ? null : new WorkspaceId($workspaceId),
            $userId === null ? null : new UserId($userId),
        );
    }

    public function newRecord(Invitation $invitation): InvitationRecord
    {
        return new InvitationRecord(
            $invitation->id()->value(),
            $invitation->tokenHash()->value(),
            $invitation->creditMicros(),
            $invitation->expiresAt(),
            $invitation->createdAt(),
            $invitation->consumedAt(),
            $invitation->workspaceId()?->value(),
            $invitation->userId()?->value(),
        );
    }

    public function sync(InvitationRecord $record, Invitation $invitation): void
    {
        $consumedAt = $invitation->consumedAt();
        $workspaceId = $invitation->workspaceId();
        $userId = $invitation->userId();
        if ($consumedAt === null || $workspaceId === null || $userId === null) {
            return;
        }
        $record->consume($consumedAt, $workspaceId->value(), $userId->value());
    }
}
