<?php

declare(strict_types=1);

namespace App\Application\Tenancy;

use App\Domain\Contract\Tenancy\MembershipRepository;
use App\Domain\Contract\Tenancy\UnitOfWork;
use App\Domain\Contract\Tenancy\WorkspaceDefaults;
use App\Domain\Contract\Tenancy\WorkspaceRepository;
use App\Domain\Tenancy\Membership;
use App\Domain\Tenancy\MembershipRole;
use App\Domain\Tenancy\User;
use App\Domain\Tenancy\Workspace;
use App\Domain\Tenancy\WorkspaceId;
use App\Domain\Tenancy\WorkspacePrefix;
use App\Domain\Exception\LimitReachedException;
use App\Domain\Tenancy\PlanLimits;
use App\Domain\Tenancy\WorkspacePlan;
use DateTimeImmutable;

final readonly class CreateWorkspace
{
    private const TRIAL_BONUS_MICROS = 5_000_000;

    private const TRIAL_DAYS = 30;

    public function __construct(
        private WorkspaceRepository $workspaces,
        private MembershipRepository $memberships,
        private WorkspaceDefaults $defaults,
        private UnitOfWork $unitOfWork,
    ) {
    }

    public function execute(User $owner, string $name, WorkspacePrefix $prefix): Workspace
    {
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

        /** @var Workspace $workspace */
        $workspace = $this->unitOfWork->run(function () use ($owner, $name, $prefix, $plan): Workspace {
            $workspace = new Workspace(WorkspaceId::generate(), $name, $prefix, creditMicros: 0, plan: $plan);
            if ($plan === WorkspacePlan::Trial) {
                $workspace->grantBonus(
                    self::TRIAL_BONUS_MICROS,
                    new DateTimeImmutable('+' . self::TRIAL_DAYS . ' days'),
                );
            }
            $this->workspaces->add($workspace);
            $this->memberships->add(new Membership($workspace->id(), $owner->id(), MembershipRole::Owner));
            $this->defaults->seed($workspace->id());

            return $workspace;
        });

        return $workspace;
    }
}
