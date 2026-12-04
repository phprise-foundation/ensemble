<?php

declare(strict_types=1);

namespace App\Application\Tenancy;

use App\Domain\Contract\Tenancy\MembershipRepository;
use App\Domain\Contract\Tenancy\SessionRepository;
use App\Domain\Contract\Tenancy\UserRepository;
use App\Domain\Exception\ConflictException;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Domain\Tenancy\User;
use App\Domain\Tenancy\UserId;

final readonly class DeleteUser
{
    public function __construct(
        private UserRepository $users,
        private MembershipRepository $memberships,
        private SessionRepository $sessions,
        private WorkspaceGuard $guard,
    ) {
    }

    public function execute(User $actor, UserId $id): void
    {
        $this->guard->assertAdmin($actor);
        if ($actor->id()->value() === $id->value()) {
            throw new ValidationException('user', 'You cannot delete your own account.');
        }
        $user = $this->users->find($id) ?? throw NotFoundException::user();
        if ($user->isAdmin() && $this->adminCount() <= 1) {
            throw ConflictException::inUse('user');
        }
        foreach ($this->memberships->forUser($id) as $membership) {
            $this->memberships->remove($membership->workspaceId(), $id);
        }
        $this->sessions->deleteForUser($id);
        $this->users->delete($user);
    }

    private function adminCount(): int
    {
        $admins = 0;
        foreach ($this->users->all() as $user) {
            if ($user->isAdmin()) {
                $admins++;
            }
        }

        return $admins;
    }
}
