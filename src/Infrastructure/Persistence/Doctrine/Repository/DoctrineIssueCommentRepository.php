<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Repository;

use App\Domain\Contract\Kanban\IssueCommentRepository;
use App\Domain\Kanban\AgentCommentFeed;
use App\Domain\Kanban\CommentCursor;
use App\Domain\Kanban\IssueComment;
use App\Domain\Kanban\IssueId;
use App\Domain\Tenancy\WorkspaceId;
use App\Infrastructure\Persistence\Doctrine\Entity\AgentRecord;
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
    public function initialAgentFeed(WorkspaceId $workspaceId): AgentCommentFeed
    {
        /** @var list<IssueCommentRecord> $records */
        $records = $this->agentQuery($workspaceId)
            ->orderBy('c.createdAt', 'DESC')
            ->addOrderBy('c.sequence', 'DESC')
            ->setMaxResults(10)
            ->getQuery()
            ->getResult();

        return $this->feedFrom(array_reverse($records));
    }

    #[Override]
    public function agentFeedAfter(WorkspaceId $workspaceId, CommentCursor $cursor): AgentCommentFeed
    {
        /** @var list<IssueCommentRecord> $records */
        $records = $this->agentQuery($workspaceId)
            ->andWhere('c.sequence > :cursor')
            ->setParameter('cursor', $cursor->value())
            ->orderBy('c.createdAt', 'ASC')
            ->addOrderBy('c.sequence', 'ASC')
            ->getQuery()
            ->getResult();

        if ($records === []) {
            return new AgentCommentFeed([], $cursor);
        }

        return $this->feedFrom($records);
    }

    private function agentQuery(WorkspaceId $workspaceId): QueryBuilder
    {
        $agentClass = AgentRecord::class;

        return $this->entityManager
            ->createQueryBuilder()
            ->select('c')
            ->from(IssueCommentRecord::class, 'c')
            ->where('c.workspaceId = :workspaceId')
            ->andWhere(
                "EXISTS (SELECT a.id FROM {$agentClass} a WHERE a.workspaceId = :workspaceId AND a.name = c.author)",
            )
            ->setParameter('workspaceId', $workspaceId->value());
    }

    /** @param list<IssueCommentRecord> $records */
    private function feedFrom(array $records): AgentCommentFeed
    {
        if ($records === []) {
            return AgentCommentFeed::empty();
        }
        $comments = array_map(
            fn(IssueCommentRecord $record): IssueComment => $this->mapper->toDomain($record),
            $records,
        );
        $last = $records[count($records) - 1];

        return new AgentCommentFeed($comments, CommentCursor::fromString((string) $last->sequence()));
    }
}
