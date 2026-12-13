<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Kanban;

use App\Domain\Exception\ValidationException;
use App\Domain\Kanban\IssueTypeColor;
use PHPUnit\Framework\TestCase;

final class IssueTypeColorTest extends TestCase
{
    private const MESSAGE = 'Issue type color is not a usable color; use a hexadecimal color such as #57d9a3.';

    public function testAcceptsLowercaseHex(): void
    {
        self::assertSame('#57d9a3', (new IssueTypeColor('#57d9a3'))->value());
    }

    public function testNormalizesUppercaseHexToLowercase(): void
    {
        self::assertSame('#57d9a3', (new IssueTypeColor('#57D9A3'))->value());
    }

    public function testRejectsNamedColor(): void
    {
        $this->assertRejected('blue');
    }

    public function testRejectsShortHex(): void
    {
        $this->assertRejected('#fff');
    }

    public function testRejectsFiveDigitHex(): void
    {
        $this->assertRejected('#12345');
    }

    public function testRejectsEmptyValue(): void
    {
        $this->assertRejected('');
    }

    private function assertRejected(string $value): void
    {
        try {
            new IssueTypeColor($value);
            self::fail('Expected the color to be rejected: ' . $value);
        } catch (ValidationException $error) {
            self::assertSame('color', $error->field());
            self::assertSame(self::MESSAGE, $error->getMessage());
        }
    }
}
