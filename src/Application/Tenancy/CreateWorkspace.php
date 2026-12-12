<?php

declare(strict_types=1);

namespace App\Application\Tenancy;

use App\Domain\Contract\Tenancy\UnitOfWork;
use App\Domain\Tenancy\User;
use App\Domain\Tenancy\Workspace;
use App\Domain\Tenancy\WorkspacePrefix;

final readonly class CreateWorkspace
{
    public function __construct(
        private ProvisionWorkspace $provision,
        private UnitOfWork $unitOfWork,
    ) {
    }

    public function execute(User $owner, string $name, WorkspacePrefix $prefix): Workspace
    {
        /** @var Workspace $workspace */
        $workspace = $this->unitOfWork->run(
            fn(): Workspace => $this->provision->execute($owner, $name, $prefix),
        );

        return $workspace;
    }
}
