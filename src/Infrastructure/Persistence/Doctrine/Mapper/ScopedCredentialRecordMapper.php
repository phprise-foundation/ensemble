<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Mapper;

use App\Domain\Security\Ciphertext;
use App\Domain\Security\Credential;
use App\Domain\Security\CredentialId;
use App\Domain\Security\CredentialScope;
use App\Domain\Security\CredentialScopeType;
use App\Domain\Security\SecretName;
use App\Domain\Tenancy\WorkspaceId;
use App\Infrastructure\Persistence\Doctrine\Entity\ScopedCredentialRecord;

final class ScopedCredentialRecordMapper
{
    public function toDomain(ScopedCredentialRecord $record): Credential
    {
        $type = CredentialScopeType::fromString($record->scopeType());

        return new Credential(
            new CredentialId($record->id()),
            new WorkspaceId($record->workspaceId()),
            new CredentialScope($type, $record->scopeId()),
            new SecretName($record->name()),
            new Ciphertext($record->ciphertext()),
            $record->createdAt(),
            $record->updatedAt(),
        );
    }

    public function newRecord(Credential $credential): ScopedCredentialRecord
    {
        return new ScopedCredentialRecord(
            $credential->id()->value(),
            $credential->workspaceId()->value(),
            $credential->scope()->type()->value,
            $credential->scope()->ownerId(),
            $credential->name()->value(),
            $credential->ciphertext()->value(),
            $credential->createdAt(),
            $credential->updatedAt(),
        );
    }

    public function sync(ScopedCredentialRecord $record, Credential $credential): void
    {
        $record->sync(
            $credential->ciphertext()->value(),
            $credential->updatedAt(),
        );
    }
}
