<?php

declare(strict_types=1);

namespace App\Domain\Exception;

use RuntimeException;

final class InvitationUnavailableException extends RuntimeException
{
    public static function used(): self
    {
        return new self('invitation has already been used');
    }

    public static function expired(): self
    {
        return new self('invitation has expired');
    }
}
