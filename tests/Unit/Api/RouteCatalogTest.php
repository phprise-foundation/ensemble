<?php

declare(strict_types=1);

namespace App\Tests\Unit\Api;

use App\Interface\Http\Api\RouteCatalog;
use App\Interface\Http\Api\RouteDefinition;
use App\Interface\Http\Tenancy\TenancyPaths;
use App\Interface\Http\Tenancy\TenancyRouter;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionNamedType;

final class RouteCatalogTest extends TestCase
{
    public function testCatalogHasNoDuplicateMethodAndPath(): void
    {
        $seen = [];
        foreach (RouteCatalog::all() as $route) {
            $key = $route->method() . ' ' . $route->path();
            self::assertArrayNotHasKey($key, $seen, 'Duplicate route: ' . $key);
            $seen[$key] = true;
        }
    }

    public function testEveryHandlerExistsOnItsController(): void
    {
        $controllers = $this->controllers();
        foreach (RouteCatalog::all() as $route) {
            if ($route->legacy()) {
                continue;
            }
            [$property, $method] = explode('.', $route->handler(), 2);
            self::assertArrayHasKey($property, $controllers, 'Unknown controller: ' . $property);
            self::assertTrue(
                method_exists($controllers[$property], $method),
                sprintf('Missing handler %s::%s', $controllers[$property], $method),
            );
        }
    }

    public function testEveryRouterDispatchActionIsCatalogued(): void
    {
        $controllers = $this->controllers();
        $file = (new ReflectionClass(TenancyRouter::class))->getFileName();
        self::assertIsString($file);
        $source = file_get_contents($file);
        self::assertIsString($source);
        $start = strpos($source, 'private function dispatch');
        self::assertNotFalse($start);
        $end = strpos($source, '/** @param list<string> $segments */', $start);
        self::assertNotFalse($end);
        $dispatch = substr($source, $start, $end - $start);
        preg_match_all('/\$this->(\w+)->(\w+)\(/', $dispatch, $matches, PREG_SET_ORDER);
        $actions = [];
        foreach ($matches as $match) {
            if (!isset($controllers[$match[1]])) {
                continue;
            }
            $actions[] = $match[1] . '.' . $match[2];
        }
        $routerActions = array_values(array_unique($actions));
        $catalogActions = array_values(array_unique(array_map(
            static fn(RouteDefinition $route): string => $route->handler(),
            array_filter(RouteCatalog::all(), static fn(RouteDefinition $route): bool => !$route->legacy()),
        )));
        sort($routerActions);
        sort($catalogActions);

        self::assertSame($catalogActions, $routerActions);
    }

    public function testTenancyRoutesAreHandledByTheTenancyRouter(): void
    {
        foreach (RouteCatalog::all() as $route) {
            if ($route->legacy()) {
                continue;
            }
            self::assertTrue(TenancyPaths::matches($route->path()), 'Not a tenancy path: ' . $route->path());
        }
    }

    public function testLegacyRoutesStayOutOfTheTenancyRouter(): void
    {
        foreach (['/api/health', '/api/login', '/api/chat', '/api/board', '/api/items', '/api/agents'] as $path) {
            self::assertFalse(TenancyPaths::matches($path), 'Unexpected tenancy path: ' . $path);
        }
    }

    /** @return array<string, class-string> */
    private function controllers(): array
    {
        $constructor = (new ReflectionClass(TenancyRouter::class))->getConstructor();
        self::assertNotNull($constructor);
        $controllers = [];
        foreach ($constructor->getParameters() as $parameter) {
            $type = $parameter->getType();
            if (!$type instanceof ReflectionNamedType) {
                continue;
            }
            $name = $type->getName();
            if (str_ends_with($name, 'Controller') && str_starts_with($name, 'App\\Interface\\Http\\')) {
                /** @var class-string $name */
                $controllers[$parameter->getName()] = $name;
            }
        }

        return $controllers;
    }
}
