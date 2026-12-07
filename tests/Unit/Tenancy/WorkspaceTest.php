<?php

declare(strict_types=1);

namespace App\Tests\Unit\Tenancy;

use App\Domain\Tenancy\Workspace;
use App\Domain\Tenancy\WorkspaceId;
use App\Domain\Tenancy\WorkspacePrefix;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class WorkspaceTest extends TestCase
{
    public function testConsumesTheBonusBeforeThePaidBalance(): void
    {
        $workspace = $this->workspace(1_000_000);
        $workspace->grantBonus(5_000_000, new DateTimeImmutable('+30 days'));
        $now = new DateTimeImmutable();

        self::assertSame(6_000_000, $workspace->availableMicros(0, $now));

        $workspace->consumeBonus(2_000_000, $now);
        self::assertSame(3_000_000, $workspace->bonusRemainingMicros($now));
        self::assertSame(4_000_000, $workspace->availableMicros(2_000_000, $now));

        $workspace->consumeBonus(4_000_000, $now);
        self::assertSame(5_000_000, $workspace->bonusConsumedMicros());
        self::assertSame(0, $workspace->availableMicros(6_000_000, $now));
    }

    public function testAnExpiredBonusIsNotAvailable(): void
    {
        $workspace = $this->workspace(2_000_000);
        $workspace->grantBonus(5_000_000, new DateTimeImmutable('-1 day'));

        self::assertSame(0, $workspace->bonusRemainingMicros(new DateTimeImmutable()));
        self::assertSame(1_000_000, $workspace->availableMicros(1_000_000, new DateTimeImmutable()));
    }

    public function testAnUnlimitedWorkspaceHasNoLimit(): void
    {
        $workspace = $this->workspace(null);

        self::assertNull($workspace->availableMicros(10_000_000, new DateTimeImmutable()));
    }

    private function workspace(?int $creditMicros): Workspace
    {
        return new Workspace(
            WorkspaceId::generate(),
            'Test',
            new WorkspacePrefix('TST'),
            creditMicros: $creditMicros,
        );
    }
}
