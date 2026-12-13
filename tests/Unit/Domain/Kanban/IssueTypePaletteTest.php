<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Kanban;

use App\Domain\Kanban\IssueTypeColor;
use App\Domain\Kanban\IssueTypePalette;
use PHPUnit\Framework\TestCase;

final class IssueTypePaletteTest extends TestCase
{
    public function testReturnsTheFirstUnusedColor(): void
    {
        self::assertSame(IssueTypePalette::first()->value(), IssueTypePalette::next([])->value());
    }

    public function testSkipsAColorAlreadyUsedByTheWorkflow(): void
    {
        $used = IssueTypePalette::next([]);
        $next = IssueTypePalette::next([$used]);

        self::assertNotSame($used->value(), $next->value());
    }

    public function testIgnoresCustomColorsOutsideThePalette(): void
    {
        self::assertSame(
            IssueTypePalette::first()->value(),
            IssueTypePalette::next([new IssueTypeColor('#123456')])->value(),
        );
    }

    public function testExhaustionRepeatsThePaletteInStableOrder(): void
    {
        $used = [];
        for ($index = 0; $index < 8; $index++) {
            $used[] = IssueTypePalette::next($used);
        }

        $repeated = IssueTypePalette::next($used);

        self::assertSame($used[0]->value(), $repeated->value());
        self::assertSame($repeated->value(), IssueTypePalette::next($used)->value());
    }

    public function testSameStartingStateGivesTheSameAssignment(): void
    {
        $used = [new IssueTypeColor('#4c9aff'), new IssueTypeColor('#123456')];

        self::assertSame(IssueTypePalette::next($used)->value(), IssueTypePalette::next($used)->value());
    }
}
