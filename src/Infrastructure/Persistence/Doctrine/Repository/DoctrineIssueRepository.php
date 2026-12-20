<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Repository;

use App\Domain\Contract\Kanban\IssueRepository;
use App\Domain\Kanban\Issue;
use App\Domain\Kanban\IssueId;
use App\Domain\Kanban\IssueKey;
use App\Domain\Kanban\StatusId;
use App\Domain\Kanban\StatusIds;
use App\Domain\Kanban\StatusType;
use App\Domain\Kanban\WorkflowId;
use App\Domain\Tenancy\WorkspaceId;
use App\Infrastructure\Persistence\Doctrine\Entity\IssueRecord;
use App\Infrastructure\Persistence\Doctrine\Entity\IssueTypeRecord;
use App\Infrastructure\Persistence\Doctrine\Entity\StatusRecord;
use App\Infrastructure\Persistence\Doctrine\Entity\WorkflowRecord;
use App\Infrastructure\Persistence\Doctrine\Mapper\IssueRecordMapper;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query\Expr\Join;
use Override;

final readonly class DoctrineIssueRepository implements IssueRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private IssueRecordMapper $mapper,
    ) {
    }

    #[Override]
    public function add(Issue $issue): void
    {
        $this->entityManager->persist($this->mapper->newRecord($issue));
        $this->entityManager->flush();
    }

    #[Override]
    public function update(Issue $issue): void
    {
        $record = $this->entityManager->find(IssueRecord::class, $issue->id()->value());
        if ($record === null) {
            return;
        }

        $this->mapper->sync($record, $issue);
        $this->entityManager->flush();
    }

    #[Override]
    public function find(WorkspaceId $workspaceId, IssueKey $key): ?Issue
    {
        /** @var IssueRecord|null $record */
        $record = $this->entityManager
            ->createQueryBuilder()
            ->select('i')
            ->from(IssueRecord::class, 'i')
            ->where('i.key = :key')
            ->andWhere('i.workspaceId = :workspaceId')
            ->setParameter('key', $key->value())
            ->setParameter('workspaceId', $workspaceId->value())
            ->getQuery()
            ->getOneOrNullResult();

        return $record === null ? null : $this->mapper->toDomain($record);
    }

    #[Override]
    public function findById(WorkspaceId $workspaceId, IssueId $id): ?Issue
    {
        /** @var IssueRecord|null $record */
        $record = $this->entityManager
            ->createQueryBuilder()
            ->select('i')
            ->from(IssueRecord::class, 'i')
            ->where('i.id = :id')
            ->andWhere('i.workspaceId = :workspaceId')
            ->setParameter('id', $id->value())
            ->setParameter('workspaceId', $workspaceId->value())
            ->getQuery()
            ->getOneOrNullResult();

        return $record === null ? null : $this->mapper->toDomain($record);
    }

    #[Override]
    public function withoutWorkdir(): array
    {
        /** @var list<IssueRecord> $records */
        $records = $this->entityManager
            ->createQueryBuilder()
            ->select('i')
            ->from(IssueRecord::class, 'i')
            ->where('i.workdirId IS NULL')
            ->getQuery()
            ->getResult();

        return array_map(fn(IssueRecord $record): Issue => $this->mapper->toDomain($record), $records);
    }

    #[Override]
    public function forChildren(WorkspaceId $workspaceId, IssueKey $parentKey): array
    {
        /** @var list<IssueRecord> $records */
        $records = $this->entityManager
            ->createQueryBuilder()
            ->select('i')
            ->from(IssueRecord::class, 'i')
            ->where('i.workspaceId = :workspaceId')
            ->andWhere('i.parentKey = :parentKey')
            ->setParameter('workspaceId', $workspaceId->value())
            ->setParameter('parentKey', $parentKey->value())
            ->orderBy('i.key', 'ASC')
            ->getQuery()
            ->getResult();

        return array_map(fn(IssueRecord $record): Issue => $this->mapper->toDomain($record), $records);
    }

    #[Override]
    public function forStatuses(WorkspaceId $workspaceId, StatusIds $statusIds): array
    {
        $ids = array_map(fn(StatusId $id): string => $id->value(), $statusIds->all());
        if ($ids === []) {
            return [];
        }

        /** @var list<IssueRecord> $records */
        $records = $this->entityManager
            ->createQueryBuilder()
            ->select('i')
            ->from(IssueRecord::class, 'i')
            ->where('i.workspaceId = :workspaceId')
            ->andWhere('i.statusId IN (:statusIds)')
            ->setParameter('workspaceId', $workspaceId->value())
            ->setParameter('statusIds', $ids)
            ->orderBy('i.rank', 'ASC')
            ->addOrderBy('i.createdAt', 'ASC')
            ->getQuery()
            ->getResult();

        return array_map(fn(IssueRecord $record): Issue => $this->mapper->toDomain($record), $records);
    }

    #[Override]
    public function forWorkspaceByPriority(WorkspaceId $workspaceId): array
    {
        /** @var list<IssueRecord> $records */
        $records = $this->entityManager
            ->createQueryBuilder()
            ->select('i')
            ->from(IssueRecord::class, 'i')
            ->join(IssueTypeRecord::class, 't', Join::WITH, 't.id = i.issueTypeId')
            ->join(WorkflowRecord::class, 'w', Join::WITH, 'w.id = t.workflowId')
            ->join(StatusRecord::class, 's', Join::WITH, 's.id = i.statusId')
            ->where('i.workspaceId = :workspaceId')
            ->setParameter('workspaceId', $workspaceId->value())
            ->orderBy('w.priority', 'ASC')
            ->addOrderBy('s.position', 'DESC')
            ->addOrderBy('i.rank', 'ASC')
            ->getQuery()
            ->getResult();

        return array_map(fn(IssueRecord $record): Issue => $this->mapper->toDomain($record), $records);
    }

    #[Override]
    public function maxRank(WorkspaceId $workspaceId, WorkflowId $workflowId): int
    {
        return (int) $this->entityManager
            ->createQueryBuilder()
            ->select('MAX(i.rank)')
            ->from(IssueRecord::class, 'i')
            ->where('i.workspaceId = :workspaceId')
            ->andWhere('i.workflowId = :workflowId')
            ->setParameter('workspaceId', $workspaceId->value())
            ->setParameter('workflowId', $workflowId->value())
            ->getQuery()
            ->getSingleScalarResult();
    }

    #[Override]
    public function countInStatus(WorkspaceId $workspaceId, StatusId $statusId, ?string $parentKey = null): int
    {
        $query = $this->entityManager
            ->createQueryBuilder()
            ->select('COUNT(i.id)')
            ->from(IssueRecord::class, 'i')
            ->where('i.workspaceId = :workspaceId')
            ->andWhere('i.statusId = :statusId')
            ->andWhere('i.archivedAt IS NULL')
            ->setParameter('workspaceId', $workspaceId->value())
            ->setParameter('statusId', $statusId->value());
        if ($parentKey === null) {
            $query->andWhere('i.parentKey IS NULL');
        } else {
            $query->andWhere('i.parentKey = :parentKey')->setParameter('parentKey', $parentKey);
        }

        return (int) $query->getQuery()->getSingleScalarResult();
    }

    #[Override]
    public function countTransitional(WorkspaceId $workspaceId, WorkflowId $workflowId, ?string $parentKey = null): int
    {
        $query = $this->entityManager
            ->createQueryBuilder()
            ->select('COUNT(i.id)')
            ->from(IssueRecord::class, 'i')
            ->join(IssueTypeRecord::class, 't', Join::WITH, 't.id = i.issueTypeId')
            ->join(StatusRecord::class, 's', Join::WITH, 's.id = i.statusId')
            ->where('i.workspaceId = :workspaceId')
            ->andWhere('t.workflowId = :workflowId')
            ->andWhere('s.type = :transitional')
            ->andWhere('i.archivedAt IS NULL')
            ->setParameter('workspaceId', $workspaceId->value())
            ->setParameter('workflowId', $workflowId->value())
            ->setParameter('transitional', StatusType::Transitional->value);
        if ($parentKey === null) {
            $query->andWhere('i.parentKey IS NULL');
        } else {
            $query->andWhere('i.parentKey = :parentKey')->setParameter('parentKey', $parentKey);
        }

        return (int) $query->getQuery()->getSingleScalarResult();
    }

    #[Override]
    public function forWorkspace(WorkspaceId $workspaceId): array
    {
        /** @var list<IssueRecord> $records */
        $records = $this->entityManager
            ->createQueryBuilder()
            ->select('i')
            ->from(IssueRecord::class, 'i')
            ->where('i.workspaceId = :workspaceId')
            ->setParameter('workspaceId', $workspaceId->value())
            ->orderBy('i.rank', 'ASC')
            ->addOrderBy('i.createdAt', 'ASC')
            ->getQuery()
            ->getResult();

        return array_map(fn(IssueRecord $record): Issue => $this->mapper->toDomain($record), $records);
    }
}
