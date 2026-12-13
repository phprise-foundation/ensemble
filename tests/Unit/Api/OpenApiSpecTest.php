<?php

declare(strict_types=1);

namespace App\Tests\Unit\Api;

use App\Interface\Http\Api\OpenApiSpec;
use App\Interface\Http\Api\RouteCatalog;
use PHPUnit\Framework\TestCase;

final class OpenApiSpecTest extends TestCase
{
    public function testBuildsAnOperationForEveryRoute(): void
    {
        $spec = (new OpenApiSpec(RouteCatalog::all()))->build('test-version');

        self::assertSame('3.1.0', $spec['openapi']);
        self::assertSame('test-version', $spec['info']['version']);
        self::assertArrayHasKey('bearerAuth', $spec['components']['securitySchemes']);
        self::assertArrayHasKey('boardAuth', $spec['components']['securitySchemes']);

        foreach (RouteCatalog::all() as $route) {
            $methods = $route->method() === 'ANY'
                ? ['get', 'post', 'patch', 'delete']
                : [strtolower($route->method())];
            foreach ($methods as $method) {
                self::assertArrayHasKey($route->path(), $spec['paths']);
                self::assertArrayHasKey($method, $spec['paths'][$route->path()]);
                self::assertSame(
                    $route->handler(),
                    $spec['paths'][$route->path()][$method]['operationId'],
                );
            }
        }
    }
}
