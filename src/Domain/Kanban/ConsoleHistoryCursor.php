<?php

declare(strict_types=1);

namespace App\Domain\Kanban;

use App\Domain\Exception\NotFoundException;
use App\Domain\Tenancy\WorkspaceId;
use DateTimeImmutable;
use DateTimeZone;
use JsonException;

final readonly class ConsoleHistoryCursor
{
    private const FORMAT = 'Y-m-d\TH:i:s\Z';

    private function __construct(
        private WorkspaceId $workspaceId,
        private DateTimeImmutable $at,
        private int $seq,
    ) {
    }

    public static function fromEntry(ConsoleHistoryEntry $entry): self
    {
        $comment = $entry->comment();

        return new self(
            $comment->workspaceId(),
            $comment->createdAt()->setTimezone(new DateTimeZone('UTC')),
            $entry->sequence(),
        );
    }

    public static function decode(?string $raw, WorkspaceId $workspaceId): ?self
    {
        if ($raw === null) {
            return null;
        }
        $payload = self::payload($raw);
        $version = $payload['v'] ?? null;
        $cursorWorkspace = $payload['w'] ?? null;
        $at = $payload['at'] ?? null;
        $seq = $payload['seq'] ?? null;
        if ($version !== 1 || ! is_string($cursorWorkspace) || ! is_string($at) || ! is_int($seq) || $seq < 1) {
            throw NotFoundException::consoleHistory();
        }
        if ($cursorWorkspace !== $workspaceId->value()) {
            throw NotFoundException::consoleHistory();
        }

        return new self($workspaceId, self::parseAt($at), $seq);
    }

    public function encode(): string
    {
        $json = json_encode([
            'v' => 1,
            'w' => $this->workspaceId->value(),
            'at' => $this->at->format(self::FORMAT),
            'seq' => $this->seq,
        ], JSON_THROW_ON_ERROR);

        return rtrim(strtr(base64_encode($json), '+/', '-_'), '=');
    }

    public function workspaceId(): WorkspaceId
    {
        return $this->workspaceId;
    }

    public function at(): DateTimeImmutable
    {
        return $this->at;
    }

    public function seq(): int
    {
        return $this->seq;
    }

    public function matches(ConsoleHistoryEntry $entry): bool
    {
        $comment = $entry->comment();

        return $this->workspaceId->equals($comment->workspaceId())
            && $entry->sequence() === $this->seq
            && $comment->createdAt()->setTimezone(new DateTimeZone('UTC')) == $this->at;
    }

    /** @return array<string, mixed> */
    private static function payload(string $raw): array
    {
        if (preg_match('/^[A-Za-z0-9_-]+$/', $raw) !== 1) {
            throw NotFoundException::consoleHistory();
        }
        try {
            $decoded = base64_decode(strtr($raw, '-_', '+/') . str_repeat('=', (4 - strlen($raw) % 4) % 4), true);
            $payload = json_decode($decoded === false ? '' : $decoded, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw NotFoundException::consoleHistory();
        }
        if (! is_array($payload)) {
            throw NotFoundException::consoleHistory();
        }

        /** @var array<string, mixed> $payload */
        return $payload;
    }

    private static function parseAt(string $value): DateTimeImmutable
    {
        $parsed = DateTimeImmutable::createFromFormat('!' . self::FORMAT, $value, new DateTimeZone('UTC'));
        if (! $parsed instanceof DateTimeImmutable || $parsed->format(self::FORMAT) !== $value) {
            throw NotFoundException::consoleHistory();
        }

        return $parsed;
    }
}
