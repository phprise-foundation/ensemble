<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Repository;

use App\Domain\Contract\Tenancy\CreditAdjustments;
use App\Domain\Tenancy\CreditAdjustment;
use App\Infrastructure\Persistence\Doctrine\Mapper\CreditAdjustmentRecordMapper;
use Doctrine\ORM\EntityManagerInterface;
use Override;

final readonly class DoctrineCreditAdjustments implements CreditAdjustments
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private CreditAdjustmentRecordMapper $mapper,
    ) {
    }

    #[Override]
    public function add(CreditAdjustment $adjustment): void
    {
        $this->entityManager->persist($this->mapper->newRecord($adjustment));
        $this->entityManager->flush();
    }
}
