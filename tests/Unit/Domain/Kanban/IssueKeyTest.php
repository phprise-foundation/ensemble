<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Kanban;

use App\Domain\Kanban\IssueKey;
use PHPUnit\Framework\TestCase;

final class IssueKeyTest extends TestCase
{
    public function testReturnsTheParsedNumericSuffix(): void
    {
        self::assertSame(123, (new IssueKey('ALP-123'))->number());
        self::assertSame(1, (new IssueKey('APP2-1'))->number());
        self::assertSame(42, (new IssueKey('AB-42'))->number());
    }
}
