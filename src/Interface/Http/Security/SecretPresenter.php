<?php

declare(strict_types=1);

namespace App\Interface\Http\Security;

use App\Domain\Security\Credential;

final class SecretPresenter
{
    /** @return array<string, mixed> */
    public function present(Credential $credential): array
    {
        return [
            'id' => $credential->id()->value(),
            'name' => $credential->name()->value(),
            'scopeType' => $credential->scope()->type()->value,
            'scopeId' => $credential->scope()->ownerId(),
            'scope' => [
                'type' => $credential->scope()->type()->value,
                'ownerId' => $credential->scope()->ownerId(),
            ],
            'createdAt' => $credential->createdAt()->format(DATE_ATOM),
            'updatedAt' => $credential->updatedAt()->format(DATE_ATOM),
        ];
    }

    /**
     * @param list<Credential> $credentials
     * @return list<array<string, mixed>>
     */
    public function presentMany(array $credentials): array
    {
        return array_map(fn(Credential $credential): array => $this->present($credential), $credentials);
    }
}
