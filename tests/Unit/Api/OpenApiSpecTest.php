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

    public function testDocumentsWorkspaceChatContract(): void
    {
        $spec = (new OpenApiSpec(RouteCatalog::all()))->build('test-version');
        $path = '/api/workspaces/{workspace}/chat/messages';
        $get = $spec['paths'][$path]['get'];
        $post = $spec['paths'][$path]['post'];

        $before = array_values(array_filter(
            $get['parameters'],
            static fn(array $parameter): bool => $parameter['name'] === 'before' && $parameter['in'] === 'query',
        ));
        self::assertCount(1, $before);
        self::assertFalse($before[0]['required']);
        self::assertSame(['type' => 'string'], $before[0]['schema']);
        self::assertSame(
            '#/components/schemas/WorkspaceChatPage',
            $get['responses']['200']['content']['application/json']['schema']['$ref'],
        );
        self::assertSame(
            ['200', '401', '403', '404', '422'],
            array_keys($get['responses']),
        );
        self::assertSame(
            '#/components/schemas/WorkspaceChatSend',
            $post['requestBody']['content']['application/json']['schema']['$ref'],
        );
        self::assertSame(
            '#/components/schemas/WorkspaceChatSent',
            $post['responses']['201']['content']['application/json']['schema']['$ref'],
        );
        self::assertSame(
            ['201', '401', '403', '404', '422'],
            array_keys($post['responses']),
        );
        self::assertSame(
            ['messages', 'hasOlder', 'olderCursor'],
            $spec['components']['schemas']['WorkspaceChatPage']['required'],
        );
        self::assertSame(
            1023,
            $spec['components']['schemas']['WorkspaceChatSend']['properties']['body']['maxLength'],
        );
    }
}
