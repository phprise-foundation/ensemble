<?php

declare(strict_types=1);

namespace App\Interface\Http\Tenancy;

use Psr\Http\Message\ServerRequestInterface;

final class AppUrl
{
    public function inviteUrl(ServerRequestInterface $request, string $token): string
    {
        return rtrim($this->baseUrl($request), '/') . '/#/invite/' . $token;
    }

    private function baseUrl(ServerRequestInterface $request): string
    {
        $configured = getenv('ENSEMBLE_APP_URL');
        if (is_string($configured) && $configured !== '') {
            return $configured;
        }

        $uri = $request->getUri();
        $host = $uri->getHost();
        if ($host === '') {
            return '/app';
        }

        $forwarded = $request->getHeaderLine('X-Forwarded-Proto');
        $scheme = $forwarded === '' ? $uri->getScheme() : explode(',', $forwarded)[0];
        if ($scheme === '') {
            $scheme = 'https';
        }

        return $scheme . '://' . $host . '/app';
    }
}
