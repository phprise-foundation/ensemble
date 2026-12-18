<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Mapper;

use App\Domain\Security\CredentialAction;
use App\Domain\Security\CredentialAudit;
use App\Domain\Security\CredentialAuditId;
use App\Domain\Security\CredentialScope;
use App\Domain\Security\CredentialScopeType;
use App\Domain\Security\SecretName;
use App\Domain\Tenancy\Login;
use App\Domain\Tenancy\UserId;
use App\Domain\Tenancy\WorkspaceId;
use App\Infrastructure\Persistence\Doctrine\Entity\CredentialAuditRecord;

final class CredentialAuditRecordMapper
{
    public function toDomain(CredentialAuditRecord $record): CredentialAudit
    {
        return new CredentialAudit(
            new CredentialAuditId($record->id()),
            new WorkspaceId($record->workspaceId()),
            new UserId($record->actorId()),
            new Login($record->actorLogin()),
            CredentialAction::fromString($record->action()),
            new CredentialScope(
                CredentialScopeType::fromString($record->scopeType()),
                $record->scopeId(),
            ),
            new SecretName($record->credentialName()),
            $record->createdAt(),
        );
    }

    public function newRecord(CredentialAudit $audit): CredentialAuditRecord
    {
        return new CredentialAuditRecord(
            $audit->id()->value(),
            $audit->workspaceId()->value(),
            $audit->actorId()->value(),
            $audit->actorLogin()->value(),
            $audit->action()->value,
            $audit->scope()->type()->value,
            $audit->scope()->ownerId(),
            $audit->credentialName()->value(),
            $audit->createdAt(),
        );
    }
}
