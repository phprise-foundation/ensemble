<?php

declare(strict_types=1);

namespace App\Interface\Http\Tenancy;

use App\Application\Tenancy\TrialCreditResult;
use DateTimeImmutable;

final readonly class TrialCreditPresenter
{
    public function __construct(private WorkspacePresenter $workspaces)
    {
    }

    /** @return array<string, mixed> */
    public function present(TrialCreditResult $result): array
    {
        $workspace = $result->workspace();
        $adjustment = $result->adjustment();

        return [
            'workspace' => $this->workspaces->present($workspace, null),
            'trial' => [
                'bonusMicros' => $workspace->bonusMicros(),
                'consumedMicros' => $workspace->bonusConsumedMicros(),
                'remainingMicros' => $workspace->bonusRemainingMicros(new DateTimeImmutable()),
                'expiresAt' => $workspace->bonusExpiresAt()?->format(DATE_ATOM),
            ],
            'adjustment' => [
                'id' => $adjustment->id()->value(),
                'kind' => $adjustment->kind()->value,
                'amountMicros' => $adjustment->amountMicros(),
                'reason' => $adjustment->reason(),
                'createdAt' => $adjustment->createdAt()->format(DATE_ATOM),
            ],
        ];
    }
}
