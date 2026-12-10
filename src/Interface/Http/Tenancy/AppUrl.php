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

        $scheme = $uri->getScheme() === '' ? 'https' : $uri->getScheme();

        return $scheme . '://' . $host . '/app';
    }
}
