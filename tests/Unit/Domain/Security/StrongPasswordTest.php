<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Security;

use App\Domain\Exception\ValidationException;
use App\Domain\Security\StrongPassword;
use PHPUnit\Framework\TestCase;

final class StrongPasswordTest extends TestCase
{
    public function testAcceptsAPasswordWithEveryRequiredClass(): void
    {
        $password = new StrongPassword('Str0ng!Pass');

        self::assertSame('Str0ng!Pass', $password->plain()->value());
    }

    public function testRejectsWeakPasswords(): void
    {
        foreach ([
            'Ab1!abc' => 'at least 8 characters',
            'str0ng!pass' => 'uppercase letter',
            'STR0NG!PASS' => 'lowercase letter',
            'Strong!Pass' => 'number',
            'StrongPass1' => 'special character',
            'Strong 1 Pass' => 'special character',
        ] as $value => $reason) {
            try {
                new StrongPassword($value);
                self::fail(sprintf('Expected "%s" to be rejected (%s).', $value, $reason));
            } catch (ValidationException $error) {
                self::assertSame('password', $error->field());
            }
        }
    }
}
