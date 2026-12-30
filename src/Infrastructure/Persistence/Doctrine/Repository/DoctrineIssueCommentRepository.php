<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Repository;

use App\Domain\Contract\Kanban\IssueCommentRepository;
use App\Domain\Kanban\ConsoleHistoryCursor;
use App\Domain\Kanban\ConsoleHistoryEntry;
use App\Domain\Kanban\IssueComment;
use App\Domain\Kanban\IssueId;
use App\Domain\Tenancy\WorkspaceId;
use App\Infrastructure\Persistence\Doctrine\Entity\IssueCommentRecord;
use App\Infrastructure\Persistence\Doctrine\Mapper\IssueCommentRecordMapper;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Override;

final readonly class DoctrineIssueCommentRepository implements IssueCommentRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private IssueCommentRecordMapper $mapper,
    ) {
    }

    #[Override]
    public function add(IssueComment $comment): void
    {
        $this->entityManager->persist($this->mapper->newRecord($comment));
        $this->entityManager->flush();
    }

    #[Override]
    public function forIssue(WorkspaceId $workspaceId, IssueId $issueId): array
    {
        /** @var list<IssueCommentRecord> $records */
        $records = $this->entityManager
            ->createQueryBuilder()
            ->select('c')
            ->from(IssueCommentRecord::class, 'c')
            ->where('c.issueId = :issueId')
            ->andWhere('c.workspaceId = :workspaceId')
            ->setParameter('issueId', $issueId->value())
            ->setParameter('workspaceId', $workspaceId->value())
            ->orderBy('c.createdAt', 'ASC')
            ->getQuery()
            ->getResult();

        return array_map(fn(IssueCommentRecord $record): IssueComment => $this->mapper->toDomain($record), $records);
    }

    #[Override]
    public function consoleLatest(WorkspaceId $workspaceId): array
    {
        return $this->console($this->consoleQuery($workspaceId), 'DESC');
    }

    #[Override]
    public function consoleBefore(WorkspaceId $workspaceId, ConsoleHistoryCursor $cursor): array
    {
        $query = $this->consoleQuery($workspaceId)
            ->andWhere('(c.createdAt < :at OR (c.createdAt = :at AND c.seq < :seq))')
            ->setParameter('at', $cursor->at())
            ->setParameter('seq', $cursor->seq());

        return $this->console($query, 'DESC');
    }

    #[Override]
    public function consoleAfter(WorkspaceId $workspaceId, ConsoleHistoryCursor $cursor): array
    {
        $query = $this->consoleQuery($workspaceId)
            ->andWhere('(c.createdAt > :at OR (c.createdAt = :at AND c.seq > :seq))')
            ->setParameter('at', $cursor->at())
            ->setParameter('seq', $cursor->seq());

        return $this->console($query, 'ASC');
    }

    #[Override]
    public function hasConsoleAnchor(WorkspaceId $workspaceId, ConsoleHistoryCursor $cursor): bool
    {
        $count = $this->consoleQuery($workspaceId)
            ->select('COUNT(c.id)')
            ->andWhere('c.createdAt = :at')
            ->andWhere('c.seq = :seq')
            ->setParameter('at', $cursor->at())
            ->setParameter('seq', $cursor->seq())
            ->getQuery()
            ->getSingleScalarResult();

        return (int) $count > 0;
    }

    private function consoleQuery(WorkspaceId $workspaceId): QueryBuilder
    {
        return $this->entityManager
            ->createQueryBuilder()
            ->select('c')
            ->from(IssueCommentRecord::class, 'c')
            ->where('c.workspaceId = :workspaceId')
            ->andWhere('c.author <> :user')
            ->setParameter('workspaceId', $workspaceId->value())
            ->setParameter('user', 'user');
    }

    /** @return list<ConsoleHistoryEntry> */
    private function console(QueryBuilder $builder, string $direction): array
    {
        $query = $builder
            ->orderBy('c.createdAt', $direction)
            ->addOrderBy('c.seq', $direction)
            ->setMaxResults(11)
            ->getQuery();
        /** @var list<IssueCommentRecord> $records */
        $records = $query->getResult();

        return array_map(fn(IssueCommentRecord $record): ConsoleHistoryEntry => new ConsoleHistoryEntry(
            $this->mapper->toDomain($record),
            $record->seq(),
        ), $records);
    }
}
