<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'invitations')]
#[ORM\UniqueConstraint(name: 'uniq_invitations_token_hash', columns: ['token_hash'])]
final class InvitationRecord
{
    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 32)]
    private string $id;

    #[ORM\Column(name: 'token_hash', type: 'string', length: 64)]
    private string $tokenHash;

    #[ORM\Column(name: 'credit_micros', type: 'integer')]
    private int $creditMicros;

    #[ORM\Column(name: 'expires_at', type: 'datetime_immutable')]
    private DateTimeImmutable $expiresAt;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'consumed_at', type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $consumedAt;

    #[ORM\Column(name: 'workspace_id', type: 'string', length: 32, nullable: true)]
    private ?string $workspaceId;

    #[ORM\Column(name: 'user_id', type: 'string', length: 32, nullable: true)]
    private ?string $userId;

    public function __construct(
        string $id,
        string $tokenHash,
        int $creditMicros,
        DateTimeImmutable $expiresAt,
        DateTimeImmutable $createdAt,
        ?DateTimeImmutable $consumedAt = null,
        ?string $workspaceId = null,
        ?string $userId = null,
    ) {
        $this->id = $id;
        $this->tokenHash = $tokenHash;
        $this->creditMicros = $creditMicros;
        $this->expiresAt = $expiresAt;
        $this->createdAt = $createdAt;
        $this->consumedAt = $consumedAt;
        $this->workspaceId = $workspaceId;
        $this->userId = $userId;
    }

    public function id(): string
    {
        return $this->id;
    }

    public function tokenHash(): string
    {
        return $this->tokenHash;
    }

    public function creditMicros(): int
    {
        return $this->creditMicros;
    }

    public function expiresAt(): DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function consumedAt(): ?DateTimeImmutable
    {
        return $this->consumedAt;
    }

    public function workspaceId(): ?string
    {
        return $this->workspaceId;
    }

    public function userId(): ?string
    {
        return $this->userId;
    }

    public function consume(DateTimeImmutable $consumedAt, string $workspaceId, string $userId): void
    {
        $this->consumedAt = $consumedAt;
        $this->workspaceId = $workspaceId;
        $this->userId = $userId;
    }
}
