<?php

declare(strict_types=1);

namespace App\Domain\Exception;

use RuntimeException;

final class WipLimitException extends RuntimeException
{
    public static function status(string $name): self
    {
        return new self('the WIP limit for the "' . $name . '" status has been reached');
    }

    public static function workflow(string $name): self
    {
        return new self('the WIP limit for the "' . $name . '" workflow has been reached');
    }
}
