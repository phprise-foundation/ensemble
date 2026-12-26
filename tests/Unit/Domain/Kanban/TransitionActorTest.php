<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Kanban;

use App\Domain\Exception\ValidationException;
use App\Domain\Kanban\TransitionActor;
use PHPUnit\Framework\TestCase;

final class TransitionActorTest extends TestCase
{
    public function testMapsLegacySystemActorToAgent(): void
    {
        self::assertSame(TransitionActor::Agent, TransitionActor::fromString('system'));
    }

    public function testRejectsAnInvalidActor(): void
    {
        $this->expectException(ValidationException::class);
        TransitionActor::fromString('invalid');
    }
}
