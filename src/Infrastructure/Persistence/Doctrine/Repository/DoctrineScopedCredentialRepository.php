<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Repository;

use App\Domain\Contract\Security\ScopedCredentialCounter;
use App\Domain\Contract\Security\ScopedCredentialRepository;
use App\Domain\Security\Credential;
use App\Domain\Security\CredentialAddress;
use App\Domain\Security\CredentialId;
use App\Domain\Security\SecretName;
use App\Domain\Tenancy\WorkspaceId;
use App\Domain\Vcs\GitRepository;
use App\Infrastructure\Persistence\Doctrine\Entity\ScopedCredentialRecord;
use App\Infrastructure\Persistence\Doctrine\Mapper\ScopedCredentialRecordMapper;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Override;

final readonly class DoctrineScopedCredentialRepository implements ScopedCredentialRepository, ScopedCredentialCounter
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ScopedCredentialRecordMapper $mapper,
    ) {
    }

    #[Override]
    public function add(Credential $credential): void
    {
        $this->entityManager->persist($this->mapper->newRecord($credential));
        $this->entityManager->flush();
    }

    #[Override]
    public function update(Credential $credential): void
    {
        $record = $this->entityManager->find(ScopedCredentialRecord::class, $credential->id()->value());
        if ($record === null) {
            return;
        }

        $this->mapper->sync($record, $credential);
        $this->entityManager->flush();
    }

    #[Override]
    public function delete(Credential $credential): void
    {
        $record = $this->entityManager->find(ScopedCredentialRecord::class, $credential->id()->value());
        if ($record === null) {
            return;
        }

        $this->entityManager->remove($record);
        $this->entityManager->flush();
    }

    #[Override]
    public function find(CredentialId $id, CredentialAddress $address): ?Credential
    {
        /** @var ScopedCredentialRecord|null $record */
        $record = $this->scopedQuery($address)
            ->andWhere('c.id = :id')
            ->setParameter('id', $id->value())
            ->getQuery()
            ->getOneOrNullResult();

        return $record === null ? null : $this->mapper->toDomain($record);
    }

    #[Override]
    public function findByName(SecretName $name, CredentialAddress $address): ?Credential
    {
        /** @var ScopedCredentialRecord|null $record */
        $record = $this->scopedQuery($address)
            ->andWhere('c.name = :name')
            ->setParameter('name', $name->value())
            ->getQuery()
            ->getOneOrNullResult();

        return $record === null ? null : $this->mapper->toDomain($record);
    }

    #[Override]
    public function findForRepository(GitRepository $repository, CredentialId $id): ?Credential
    {
        $workspace = CredentialAddress::workspace($repository->workspaceId());
        $credential = $this->find($id, $workspace);
        if ($credential !== null) {
            return $credential;
        }

        return $this->find($id, CredentialAddress::source($repository->workspaceId(), $repository->id()));
    }

    #[Override]
    public function all(CredentialAddress $address): array
    {
        /** @var list<ScopedCredentialRecord> $records */
        $records = $this->scopedQuery($address)
            ->orderBy('c.name', 'ASC')
            ->getQuery()
            ->getResult();

        return array_map(fn(ScopedCredentialRecord $record): Credential => $this->mapper->toDomain($record), $records);
    }

    #[Override]
    public function countInWorkspace(WorkspaceId $workspaceId): int
    {
        $count = $this->entityManager
            ->createQueryBuilder()
            ->select('COUNT(c.id)')
            ->from(ScopedCredentialRecord::class, 'c')
            ->where('c.workspaceId = :workspaceId')
            ->setParameter('workspaceId', $workspaceId->value())
            ->getQuery()
            ->getSingleScalarResult();

        return (int) $count;
    }

    private function scopedQuery(CredentialAddress $address): QueryBuilder
    {
        return $this->entityManager
            ->createQueryBuilder()
            ->select('c')
            ->from(ScopedCredentialRecord::class, 'c')
            ->where('c.workspaceId = :workspaceId')
            ->andWhere('c.scopeType = :scopeType')
            ->andWhere('c.scopeId = :scopeId')
            ->setParameter('workspaceId', $address->workspaceId()->value())
            ->setParameter('scopeType', $address->scope()->type()->value)
            ->setParameter('scopeId', $address->scope()->ownerId());
    }
}
