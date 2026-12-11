<?php

declare(strict_types=1);

namespace App\Interface\Http\Api;

enum RouteAuth: string
{
    case Public = 'public';
    case Bearer = 'bearer';
    case Member = 'member';
    case Manager = 'manager';
    case Admin = 'admin';
    case Board = 'board';

    public static function fromString(string $value): self
    {
        return self::tryFrom($value)
            ?? throw new \InvalidArgumentException(sprintf('Unknown route auth "%s".', $value));
    }
}
