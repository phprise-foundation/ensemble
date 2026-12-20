<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Repository;

use App\Domain\Contract\Runner\StageFailureRepository;
use App\Domain\Kanban\IssueId;
use App\Domain\Kanban\StatusId;
use App\Domain\Runner\ExecutionFailureKind;
use App\Domain\Runner\StageFailure;
use App\Domain\Team\AgentId;
use App\Domain\Tenancy\WorkspaceId;
use App\Infrastructure\Persistence\Doctrine\Entity\StageFailureRecord;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Override;

final readonly class DoctrineStageFailureRepository implements StageFailureRepository
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    #[Override]
    public function record(
        WorkspaceId $workspaceId,
        AgentId $agentId,
        IssueId $issueId,
        StatusId $statusId,
        DateTimeImmutable $now,
        ExecutionFailureKind $kind,
        string $reason,
    ): int {
        $day = $now->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d');
        $record = $this->findRecord($workspaceId, $agentId, $issueId, $statusId, $day);
        if ($record === null) {
            $record = new StageFailureRecord(
                bin2hex(random_bytes(16)),
                $workspaceId->value(),
                $agentId->value(),
                $issueId->value(),
                $statusId->value(),
                $day,
                0,
                $kind->value,
                '',
                $now,
            );
            $this->entityManager->persist($record);
        }
        $record->bump($kind->value, $reason, $now);
        $this->entityManager->flush();

        return $record->failureCount();
    }

    #[Override]
    public function count(
        WorkspaceId $workspaceId,
        AgentId $agentId,
        IssueId $issueId,
        StatusId $statusId,
        DateTimeImmutable $now,
    ): int {
        $record = $this->findRecord($workspaceId, $agentId, $issueId, $statusId, $now->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d'));

        return $record?->failureCount() ?? 0;
    }

    #[Override]
    public function forIssue(WorkspaceId $workspaceId, IssueId $issueId, DateTimeImmutable $now): array
    {
        /** @var list<StageFailureRecord> $records */
        $records = $this->entityManager
            ->createQueryBuilder()
            ->select('f')
            ->from(StageFailureRecord::class, 'f')
            ->where('f.workspaceId = :workspace')
            ->andWhere('f.issueId = :issue')
            ->andWhere('f.failureDay = :day')
            ->setParameter('workspace', $workspaceId->value())
            ->setParameter('issue', $issueId->value())
            ->setParameter('day', $now->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d'))
            ->orderBy('f.updatedAt', 'DESC')
            ->getQuery()
            ->getResult();

        return array_map(static fn(StageFailureRecord $record): StageFailure => new StageFailure(
            new WorkspaceId($record->workspaceId()),
            new AgentId($record->agentId()),
            new IssueId($record->issueId()),
            new StatusId($record->statusId()),
            $record->failureDay(),
            $record->failureCount(),
            ExecutionFailureKind::tryFrom($record->lastFailureKind()) ?? ExecutionFailureKind::Other,
            $record->lastFailureReason(),
        ), $records);
    }

    private function findRecord(
        WorkspaceId $workspaceId,
        AgentId $agentId,
        IssueId $issueId,
        StatusId $statusId,
        string $day,
    ): ?StageFailureRecord {
        /** @var StageFailureRecord|null $record */
        $record = $this->entityManager
            ->createQueryBuilder()
            ->select('f')
            ->from(StageFailureRecord::class, 'f')
            ->where('f.workspaceId = :workspace')
            ->andWhere('f.agentId = :agent')
            ->andWhere('f.issueId = :issue')
            ->andWhere('f.statusId = :status')
            ->andWhere('f.failureDay = :day')
            ->setParameter('workspace', $workspaceId->value())
            ->setParameter('agent', $agentId->value())
            ->setParameter('issue', $issueId->value())
            ->setParameter('status', $statusId->value())
            ->setParameter('day', $day)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return $record;
    }
}
