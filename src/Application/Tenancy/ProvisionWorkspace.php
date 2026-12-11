<?php

declare(strict_types=1);

namespace App\Application\Tenancy;

use App\Domain\Contract\Tenancy\CreditAdjustments;
use App\Domain\Contract\Tenancy\MembershipRepository;
use App\Domain\Contract\Tenancy\WorkspaceDefaults;
use App\Domain\Contract\Tenancy\WorkspaceRepository;
use App\Domain\Exception\LimitReachedException;
use App\Domain\Tenancy\CreditAdjustment;
use App\Domain\Tenancy\CreditAdjustmentId;
use App\Domain\Tenancy\CreditAdjustmentKind;
use App\Domain\Tenancy\Membership;
use App\Domain\Tenancy\MembershipRole;
use App\Domain\Tenancy\PlanLimits;
use App\Domain\Tenancy\User;
use App\Domain\Tenancy\Workspace;
use App\Domain\Tenancy\WorkspaceId;
use App\Domain\Tenancy\WorkspacePlan;
use App\Domain\Tenancy\WorkspacePrefix;
use DateTimeImmutable;

final readonly class ProvisionWorkspace
{
    public function __construct(
        private WorkspaceRepository $workspaces,
        private MembershipRepository $memberships,
        private WorkspaceDefaults $defaults,
        private CreditAdjustments $adjustments,
    ) {
    }

    public function execute(
        User $owner,
        string $name,
        WorkspacePrefix $prefix,
        ?int $trialBonusMicros = null,
    ): Workspace {
        $owned = array_filter(
            $this->memberships->forUser($owner->id()),
            static fn(Membership $membership): bool => $membership->isOwner(),
        );
        $paid = $owner->isAdmin() || $owner->paidAt() !== null;
        $plan = $paid ? WorkspacePlan::Paid : WorkspacePlan::Trial;
        $limit = $plan->workspacesPerUser();
        if (count($owned) >= $limit) {
            throw LimitReachedException::for('workspaces per user', $limit);
        }

        $workspace = new Workspace(WorkspaceId::generate(), $name, $prefix, creditMicros: 0, plan: $plan);
        if ($plan === WorkspacePlan::Trial) {
            $now = new DateTimeImmutable();
            $bonus = $trialBonusMicros ?? PlanLimits::TRIAL_BONUS_MICROS;
            $workspace->grantBonus(
                $bonus,
                $now->modify('+' . PlanLimits::TRIAL_BONUS_DAYS . ' days'),
            );
            if ($bonus > 0) {
                $this->adjustments->add(new CreditAdjustment(
                    CreditAdjustmentId::generate(),
                    $workspace->id(),
                    $owner->id(),
                    CreditAdjustmentKind::TrialGrant,
                    $bonus,
                    'Initial trial bonus',
                    $workspace->bonusMicros(),
                    $workspace->bonusConsumedMicros(),
                    $workspace->bonusExpiresAt(),
                    $now,
                ));
            }
        }
        $this->workspaces->add($workspace);
        $this->memberships->add(new Membership($workspace->id(), $owner->id(), MembershipRole::Owner));
        $this->defaults->seed($workspace->id());

        return $workspace;
    }
}
