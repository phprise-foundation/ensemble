<?php

declare(strict_types=1);

namespace App\Domain\Model;

use App\Domain\Exception\ValidationException;

final readonly class ModelLimits
{
    public function __construct(
        private int $requestsPerMinute,
        private int $tokensPerMinute,
    ) {
        if ($requestsPerMinute <= 0 || $tokensPerMinute <= 0) {
            throw new ValidationException('limits', 'The model limits must be positive.');
        }
    }

    public function requestsPerMinute(): int
    {
        return $this->requestsPerMinute;
    }

    public function tokensPerMinute(): int
    {
        return $this->tokensPerMinute;
    }
}
