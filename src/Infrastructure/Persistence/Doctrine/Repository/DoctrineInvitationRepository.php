<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Repository;

use App\Domain\Contract\Tenancy\InvitationRepository;
use App\Domain\Tenancy\Invitation;
use App\Domain\Tenancy\InvitationTokenHash;
use App\Infrastructure\Persistence\Doctrine\Entity\InvitationRecord;
use App\Infrastructure\Persistence\Doctrine\Mapper\InvitationRecordMapper;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Override;

final readonly class DoctrineInvitationRepository implements InvitationRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private InvitationRecordMapper $mapper,
    ) {
    }

    #[Override]
    public function add(Invitation $invitation): void
    {
        $this->entityManager->persist($this->mapper->newRecord($invitation));
        $this->entityManager->flush();
    }

    #[Override]
    public function update(Invitation $invitation): void
    {
        $record = $this->entityManager->find(InvitationRecord::class, $invitation->id()->value());
        if ($record === null) {
            return;
        }

        $this->mapper->sync($record, $invitation);
        $this->entityManager->flush();
    }

    #[Override]
    public function findByTokenHash(InvitationTokenHash $tokenHash): ?Invitation
    {
        $record = $this->findRecord($tokenHash);

        return $record === null ? null : $this->mapper->toDomain($record);
    }

    #[Override]
    public function findForUpdate(InvitationTokenHash $tokenHash): ?Invitation
    {
        $record = $this->findRecord($tokenHash, LockMode::PESSIMISTIC_WRITE);

        return $record === null ? null : $this->mapper->toDomain($record);
    }

    private function findRecord(InvitationTokenHash $tokenHash, ?LockMode $lockMode = null): ?InvitationRecord
    {
        $query = $this->entityManager
            ->createQueryBuilder()
            ->select('i')
            ->from(InvitationRecord::class, 'i')
            ->where('i.tokenHash = :tokenHash')
            ->setParameter('tokenHash', $tokenHash->value())
            ->getQuery();
        if ($lockMode !== null) {
            $query->setLockMode($lockMode);
        }

        /** @var InvitationRecord|null $record */
        $record = $query->getOneOrNullResult();

        return $record;
    }
}
