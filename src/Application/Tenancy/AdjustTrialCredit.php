<?php

declare(strict_types=1);

namespace App\Application\Tenancy;

use App\Domain\Contract\Tenancy\CreditAdjustments;
use App\Domain\Contract\Tenancy\UnitOfWork;
use App\Domain\Contract\Tenancy\WorkspaceRepository;
use App\Domain\Exception\ConflictException;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Domain\Tenancy\CreditAdjustment;
use App\Domain\Tenancy\CreditAdjustmentId;
use App\Domain\Tenancy\CreditAdjustmentKind;
use App\Domain\Tenancy\User;
use App\Domain\Tenancy\WorkspaceId;
use App\Domain\Tenancy\WorkspacePlan;
use DateTimeImmutable;

final readonly class AdjustTrialCredit
{
    public function __construct(
        private WorkspaceGuard $guard,
        private WorkspaceRepository $workspaces,
        private CreditAdjustments $adjustments,
        private UnitOfWork $unitOfWork,
    ) {
    }

    public function execute(
        User $actor,
        WorkspaceId $workspaceId,
        int $amountMicros,
        CreditAdjustmentKind $kind,
        string $reason,
    ): TrialCreditResult {
        $this->guard->assertAdmin($actor);

        /** @var TrialCreditResult $result */
        $result = $this->unitOfWork->run(function () use (
            $actor,
            $workspaceId,
            $amountMicros,
            $kind,
            $reason,
        ): TrialCreditResult {
            $workspace = $this->workspaces->findForUpdate($workspaceId) ?? throw NotFoundException::workspace();
            if ($workspace->plan() !== WorkspacePlan::Trial) {
                throw ConflictException::trialOnly();
            }
            $now = new DateTimeImmutable();
            match ($kind) {
                CreditAdjustmentKind::TrialAdd => $workspace->addTrialCredit($amountMicros, $now),
                CreditAdjustmentKind::TrialRemove => $workspace->removeTrialCredit($amountMicros, $now),
                default => throw new ValidationException('kind', 'Only trial add and remove are supported.'),
            };
            $this->workspaces->update($workspace);
            $adjustment = new CreditAdjustment(
                CreditAdjustmentId::generate(),
                $workspace->id(),
                $actor->id(),
                $kind,
                $amountMicros,
                $reason,
                $workspace->bonusMicros(),
                $workspace->bonusConsumedMicros(),
                $workspace->bonusExpiresAt(),
                $now,
            );
            $this->adjustments->add($adjustment);

            return new TrialCreditResult($workspace, $adjustment);
        });

        return $result;
    }
}
