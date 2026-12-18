<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Repository;

use App\Domain\Contract\Security\CredentialAuditRepository;
use App\Domain\Security\CredentialAudit;
use App\Domain\Security\CredentialScope;
use App\Domain\Tenancy\WorkspaceId;
use App\Infrastructure\Persistence\Doctrine\Entity\CredentialAuditRecord;
use App\Infrastructure\Persistence\Doctrine\Mapper\CredentialAuditRecordMapper;
use Doctrine\ORM\EntityManagerInterface;
use Override;

final readonly class DoctrineCredentialAuditRepository implements CredentialAuditRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private CredentialAuditRecordMapper $mapper,
    ) {
    }

    #[Override]
    public function append(CredentialAudit $audit): void
    {
        $this->entityManager->persist($this->mapper->newRecord($audit));
        $this->entityManager->flush();
    }

    #[Override]
    public function forScope(WorkspaceId $workspaceId, CredentialScope $scope): array
    {
        /** @var list<CredentialAuditRecord> $records */
        $records = $this->entityManager
            ->createQueryBuilder()
            ->select('a')
            ->from(CredentialAuditRecord::class, 'a')
            ->where('a.workspaceId = :workspaceId')
            ->andWhere('a.scopeType = :scopeType')
            ->andWhere('a.scopeId = :scopeId')
            ->setParameter('workspaceId', $workspaceId->value())
            ->setParameter('scopeType', $scope->type()->value)
            ->setParameter('scopeId', $scope->ownerId())
            ->orderBy('a.createdAt', 'ASC')
            ->getQuery()
            ->getResult();

        return array_map(fn(CredentialAuditRecord $record): CredentialAudit => $this->mapper->toDomain($record), $records);
    }

    #[Override]
    public function all(WorkspaceId $workspaceId): array
    {
        /** @var list<CredentialAuditRecord> $records */
        $records = $this->entityManager
            ->createQueryBuilder()
            ->select('a')
            ->from(CredentialAuditRecord::class, 'a')
            ->where('a.workspaceId = :workspaceId')
            ->setParameter('workspaceId', $workspaceId->value())
            ->orderBy('a.createdAt', 'ASC')
            ->getQuery()
            ->getResult();

        return array_map(fn(CredentialAuditRecord $record): CredentialAudit => $this->mapper->toDomain($record), $records);
    }
}
