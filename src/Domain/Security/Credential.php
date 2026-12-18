<?php

declare(strict_types=1);

namespace App\Domain\Security;

use App\Domain\Tenancy\WorkspaceId;
use DateTimeImmutable;

final class Credential
{
    private SecretName $name;
    private Ciphertext $ciphertext;
    private ?DateTimeImmutable $updatedAt;

    public function __construct(
        private readonly CredentialId $id,
        private readonly WorkspaceId $workspaceId,
        private readonly CredentialScope $scope,
        SecretName $name,
        Ciphertext $ciphertext,
        private readonly ?DateTimeImmutable $createdAt = null,
        ?DateTimeImmutable $updatedAt = null,
    ) {
        $this->name = $name;
        $this->ciphertext = $ciphertext;
        $this->updatedAt = $updatedAt;
    }

    public function id(): CredentialId
    {
        return $this->id;
    }

    public function workspaceId(): WorkspaceId
    {
        return $this->workspaceId;
    }

    public function scope(): CredentialScope
    {
        return $this->scope;
    }

    public function name(): SecretName
    {
        return $this->name;
    }

    public function ciphertext(): Ciphertext
    {
        return $this->ciphertext;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt ?? new DateTimeImmutable();
    }

    public function updatedAt(): DateTimeImmutable
    {
        return $this->updatedAt ?? $this->createdAt();
    }

    public function rotate(Ciphertext $ciphertext, ?DateTimeImmutable $at = null): void
    {
        $this->ciphertext = $ciphertext;
        $this->updatedAt = $at ?? new DateTimeImmutable();
    }
}
