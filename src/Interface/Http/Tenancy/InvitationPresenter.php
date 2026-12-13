<?php

declare(strict_types=1);

namespace App\Interface\Http\Tenancy;

use App\Domain\Tenancy\Invitation;

final class InvitationPresenter
{
    /** @return array<string, mixed> */
    public function present(Invitation $invitation, ?string $token = null, ?string $url = null): array
    {
        $payload = [
            'id' => $invitation->id()->value(),
            'creditMicros' => $invitation->creditMicros(),
            'expiresAt' => $invitation->expiresAt()->format(DATE_ATOM),
            'createdAt' => $invitation->createdAt()->format(DATE_ATOM),
            'usedAt' => $invitation->consumedAt()?->format(DATE_ATOM),
        ];
        if ($token !== null) {
            $payload['token'] = $token;
        }
        if ($url !== null) {
            $payload['url'] = $url;
        }

        return $payload;
    }
}
