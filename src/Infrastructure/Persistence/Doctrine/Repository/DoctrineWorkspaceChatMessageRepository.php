<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Repository;

use App\Domain\Tenancy\WorkspaceId;
use App\Domain\WorkspaceChat\WorkspaceChatMessage;
use App\Domain\WorkspaceChat\WorkspaceChatMessageId;
use App\Domain\WorkspaceChat\WorkspaceChatMessageRepository;
use App\Infrastructure\Persistence\Doctrine\Entity\WorkspaceChatMessageRecord;
use App\Infrastructure\Persistence\Doctrine\Mapper\WorkspaceChatMessageRecordMapper;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Override;

final readonly class DoctrineWorkspaceChatMessageRepository implements WorkspaceChatMessageRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private WorkspaceChatMessageRecordMapper $mapper,
    ) {
    }

    #[Override]
    public function add(WorkspaceChatMessage $message): void
    {
        $this->entityManager->persist($this->mapper->newRecord($message));
        $this->entityManager->flush();
    }

    #[Override]
    public function find(WorkspaceId $workspaceId, WorkspaceChatMessageId $messageId): ?WorkspaceChatMessage
    {
        $record = $this->record($workspaceId, $messageId);

        return $record === null ? null : $this->mapper->toDomain($record);
    }

    #[Override]
    public function latestFirst(WorkspaceId $workspaceId, int $limit): array
    {
        /** @var list<WorkspaceChatMessageRecord> $records */
        $records = $this->ordered($workspaceId, $limit)->getQuery()->getResult();

        return $this->map($records);
    }

    #[Override]
    public function beforeLatestFirst(
        WorkspaceId $workspaceId,
        WorkspaceChatMessageId $messageId,
        int $limit,
    ): array {
        $anchor = $this->record($workspaceId, $messageId);
        if ($anchor === null) {
            return [];
        }
        /** @var list<WorkspaceChatMessageRecord> $records */
        $records = $this->ordered($workspaceId, $limit)
            ->andWhere('m.sequence < :sequence')
            ->setParameter('sequence', $anchor->sequence())
            ->getQuery()
            ->getResult();

        return $this->map($records);
    }

    private function record(
        WorkspaceId $workspaceId,
        WorkspaceChatMessageId $messageId,
    ): ?WorkspaceChatMessageRecord {
        /** @var WorkspaceChatMessageRecord|null $record */
        $record = $this->entityManager
            ->createQueryBuilder()
            ->select('m')
            ->from(WorkspaceChatMessageRecord::class, 'm')
            ->where('m.id = :id')
            ->andWhere('m.workspaceId = :workspaceId')
            ->setParameter('id', $messageId->value())
            ->setParameter('workspaceId', $workspaceId->value())
            ->getQuery()
            ->getOneOrNullResult();

        return $record;
    }

    private function ordered(WorkspaceId $workspaceId, int $limit): QueryBuilder
    {
        return $this->entityManager
            ->createQueryBuilder()
            ->select('m')
            ->from(WorkspaceChatMessageRecord::class, 'm')
            ->where('m.workspaceId = :workspaceId')
            ->setParameter('workspaceId', $workspaceId->value())
            ->orderBy('m.sequence', 'DESC')
            ->setMaxResults($limit);
    }

    /**
     * @param list<WorkspaceChatMessageRecord> $records
     * @return list<WorkspaceChatMessage>
     */
    private function map(array $records): array
    {
        return array_map(
            fn(WorkspaceChatMessageRecord $record): WorkspaceChatMessage => $this->mapper->toDomain($record),
            $records,
        );
    }
}
