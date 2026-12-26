<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\WorkspaceChat;

use App\Domain\Exception\ValidationException;
use App\Domain\WorkspaceChat\WorkspaceChatBody;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class WorkspaceChatBodyTest extends TestCase
{
    #[DataProvider('blankBodies')]
    public function testRejectsBlankBodies(string $body): void
    {
        $this->expectException(ValidationException::class);

        WorkspaceChatBody::fromString($body);
    }

    /** @return array<string, array{string}> */
    public static function blankBodies(): array
    {
        return [
            'empty' => [''],
            'spaces' => ['   '],
            'tabs and newlines' => ["\t\r\n  "],
            'no-break space' => ["\u{00A0}\u{00A0}"],
            'em space' => ["\u{2003}"],
            'line separator' => ["\u{2028}"],
            'paragraph separator' => ["\u{2029}"],
            'ideographic space' => ["\u{3000}"],
            'next line' => ["\u{0085}"],
            'byte order mark' => ["\u{FEFF}"],
            'zero width space' => ["\u{200B}"],
        ];
    }

    public function testAcceptsBodyWithExactly1023CodePointsAndPreservesIt(): void
    {
        $body = str_repeat("á😀\n", 341);

        self::assertSame(1023, mb_strlen($body, 'UTF-8'));
        self::assertSame($body, WorkspaceChatBody::fromString($body)->value());
    }

    public function testRejectsBodyWith1024CodePoints(): void
    {
        $this->expectException(ValidationException::class);

        WorkspaceChatBody::fromString(str_repeat('a', 1024));
    }

    public function testPreservesSurroundingWhitespace(): void
    {
        $body = "  conteúdo com acentos e emoji 😀\n";

        self::assertSame($body, WorkspaceChatBody::fromString($body)->value());
    }
}
