<?php

declare(strict_types=1);

namespace App\Domain\Exception;

use RuntimeException;

final class LimitReachedException extends RuntimeException
{
    private function __construct(private readonly string $limit, string $message)
    {
        parent::__construct($message);
    }

    public static function for(string $limit, int $maximum): self
    {
        return new self($limit, sprintf('Free plan limit reached: %s (max %d).', $limit, $maximum));
    }

    public function limit(): string
    {
        return $this->limit;
    }
}
