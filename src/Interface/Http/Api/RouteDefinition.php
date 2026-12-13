<?php

declare(strict_types=1);

namespace App\Interface\Http\Api;

final readonly class RouteDefinition
{
    public function __construct(
        private string $method,
        private string $path,
        private string $handler,
        private RouteAuth $auth,
        private string $summary,
        private string $tag,
        private bool $legacy = false,
    ) {
        if (!in_array($this->method, ['GET', 'POST', 'PATCH', 'DELETE', 'ANY'], true)) {
            throw new \InvalidArgumentException('Unsupported HTTP method: ' . $this->method);
        }
        if (!str_starts_with($this->path, '/api/')) {
            throw new \InvalidArgumentException('API routes must start with /api/: ' . $this->path);
        }
        if ($this->handler === '') {
            throw new \InvalidArgumentException('A route handler is required.');
        }
        if ($this->tag === '') {
            throw new \InvalidArgumentException('A route tag is required.');
        }
    }

    public function method(): string
    {
        return $this->method;
    }

    public function path(): string
    {
        return $this->path;
    }

    public function handler(): string
    {
        return $this->handler;
    }

    public function auth(): RouteAuth
    {
        return $this->auth;
    }

    public function summary(): string
    {
        return $this->summary;
    }

    public function tag(): string
    {
        return $this->tag;
    }

    public function legacy(): bool
    {
        return $this->legacy;
    }
}
