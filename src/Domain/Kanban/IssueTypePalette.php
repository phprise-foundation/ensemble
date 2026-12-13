<?php

declare(strict_types=1);

namespace App\Domain\Kanban;

final class IssueTypePalette
{
    private const COLORS = [
        '#57d9a3',
        '#4c9aff',
        '#ff991f',
        '#8777d9',
        '#00b8d9',
        '#36b37e',
        '#ff5630',
        '#ffab00',
    ];

    /** @param list<IssueTypeColor> $used */
    public static function next(array $used): IssueTypeColor
    {
        $palette = self::colors();
        $taken = array_map(static fn(IssueTypeColor $color): string => $color->value(), $used);
        foreach ($palette as $color) {
            if (!in_array($color->value(), $taken, true)) {
                return $color;
            }
        }

        return $palette[count($used) % count($palette)];
    }

    public static function first(): IssueTypeColor
    {
        return self::colors()[0];
    }

    /** @return list<IssueTypeColor> */
    private static function colors(): array
    {
        return array_map(static fn(string $value): IssueTypeColor => new IssueTypeColor($value), self::COLORS);
    }
}
