<?php

declare(strict_types=1);

namespace App\Interface\Http\Api;

final readonly class OpenApiSpec
{
    /** @param list<RouteDefinition> $routes */
    public function __construct(private array $routes)
    {
    }

    /** @return array<string, mixed> */
    public function build(string $version): array
    {
        return [
            'openapi' => '3.1.0',
            'info' => [
                'title' => 'Ensemble API',
                'version' => $version,
            ],
            'servers' => [['url' => '/']],
            'tags' => $this->tags(),
            'paths' => $this->paths(),
            'components' => [
                'securitySchemes' => [
                    'bearerAuth' => [
                        'type' => 'http',
                        'scheme' => 'bearer',
                        'description' => 'Session token returned by POST /api/auth/login.',
                    ],
                    'boardAuth' => [
                        'type' => 'http',
                        'scheme' => 'bearer',
                        'description' => 'Legacy BOARD_PASSWORD bearer token.',
                    ],
                ],
                'schemas' => $this->schemas(),
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function paths(): array
    {
        $paths = [];
        foreach ($this->routes as $route) {
            foreach ($this->methods($route) as $method) {
                $paths[$route->path()][$method] = $this->operation($route);
            }
        }
        ksort($paths);

        return $paths;
    }

    /** @return list<string> */
    private function methods(RouteDefinition $route): array
    {
        if ($route->method() === 'ANY') {
            return ['get', 'post', 'patch', 'delete'];
        }

        return [strtolower($route->method())];
    }

    /** @return array<string, mixed> */
    private function schemas(): array
    {
        return [
            'Error' => $this->errorSchema(),
            'WorkspaceChatMessage' => $this->workspaceChatMessageSchema(),
            'WorkspaceChatPage' => $this->workspaceChatPageSchema(),
            'WorkspaceChatSend' => $this->workspaceChatSendSchema(),
            'WorkspaceChatSent' => $this->workspaceChatSentSchema(),
        ];
    }

    /** @return array<string, mixed> */
    private function errorSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'error' => ['type' => 'string'],
                'field' => ['type' => 'string'],
                'limit' => ['type' => 'string'],
                'unavailable' => ['type' => 'boolean'],
            ],
            'required' => ['error'],
        ];
    }

    /** @return array<string, mixed> */
    private function workspaceChatMessageSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'id' => ['type' => 'string'],
                'author' => ['type' => 'string'],
                'body' => ['type' => 'string'],
                'createdAt' => ['type' => 'string', 'format' => 'date-time'],
            ],
            'required' => ['id', 'author', 'body', 'createdAt'],
        ];
    }

    /** @return array<string, mixed> */
    private function workspaceChatPageSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'messages' => [
                    'type' => 'array',
                    'items' => ['$ref' => '#/components/schemas/WorkspaceChatMessage'],
                ],
                'hasOlder' => ['type' => 'boolean'],
                'olderCursor' => ['type' => ['string', 'null']],
            ],
            'required' => ['messages', 'hasOlder', 'olderCursor'],
        ];
    }

    /** @return array<string, mixed> */
    private function workspaceChatSendSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'body' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 1023],
            ],
            'required' => ['body'],
        ];
    }

    /** @return array<string, mixed> */
    private function workspaceChatSentSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'message' => ['$ref' => '#/components/schemas/WorkspaceChatMessage'],
            ],
            'required' => ['message'],
        ];
    }

    /** @return array<string, mixed> */
    private function operation(RouteDefinition $route): array
    {
        return match ($route->handler()) {
            'workspaceChat.messages' => $this->workspaceChatMessagesOperation($route),
            'workspaceChat.send' => $this->workspaceChatSendOperation($route),
            default => $this->baseOperation($route),
        };
    }

    /** @return array<string, mixed> */
    private function baseOperation(RouteDefinition $route): array
    {
        $operation = [
            'operationId' => $route->handler(),
            'summary' => $route->summary(),
            'tags' => [$route->tag()],
            'parameters' => $this->parameters($route->path()),
            'responses' => $this->responses(),
        ];
        if ($route->legacy()) {
            $operation['deprecated'] = true;
        }
        $security = $this->security($route->auth());
        if ($security !== []) {
            $operation['security'] = $security;
        }
        $role = $this->role($route->auth());
        if ($role !== null) {
            $operation['x-required-role'] = $role;
        }

        return $operation;
    }

    /** @return array<string, mixed> */
    private function workspaceChatMessagesOperation(RouteDefinition $route): array
    {
        $operation = $this->baseOperation($route);
        $operation['parameters'][] = [
            'name' => 'before',
            'in' => 'query',
            'required' => false,
            'description' => 'Cursor with the id of the oldest loaded message.',
            'schema' => ['type' => 'string'],
        ];
        $operation['responses'] = [
            '200' => $this->jsonResponse('Chronological page of messages', 'WorkspaceChatPage'),
            '401' => $this->errorResponse('Authentication required'),
            '403' => $this->errorResponse('Access denied'),
            '404' => $this->errorResponse('Workspace not found'),
            '422' => $this->errorResponse('Validation failed'),
        ];

        return $operation;
    }

    /** @return array<string, mixed> */
    private function workspaceChatSendOperation(RouteDefinition $route): array
    {
        $operation = $this->baseOperation($route);
        $operation['requestBody'] = [
            'required' => true,
            'content' => [
                'application/json' => [
                    'schema' => ['$ref' => '#/components/schemas/WorkspaceChatSend'],
                ],
            ],
        ];
        $operation['responses'] = [
            '201' => $this->jsonResponse('Message created', 'WorkspaceChatSent'),
            '401' => $this->errorResponse('Authentication required'),
            '403' => $this->errorResponse('Access denied'),
            '404' => $this->errorResponse('Workspace not found'),
            '422' => $this->errorResponse('Validation failed'),
        ];

        return $operation;
    }

    /** @return array<string, mixed> */
    private function jsonResponse(string $description, string $schema): array
    {
        return [
            'description' => $description,
            'content' => [
                'application/json' => [
                    'schema' => ['$ref' => '#/components/schemas/' . $schema],
                ],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function errorResponse(string $description): array
    {
        return $this->jsonResponse($description, 'Error');
    }

    /** @return list<array<string, mixed>> */
    private function parameters(string $path): array
    {
        preg_match_all('/\{([a-zA-Z0-9_]+)\}/', $path, $matches);
        $parameters = [];
        foreach (array_unique($matches[1]) as $name) {
            $parameters[] = [
                'name' => $name,
                'in' => 'path',
                'required' => true,
                'schema' => ['type' => 'string'],
            ];
        }

        return $parameters;
    }

    /** @return array<array-key, mixed> */
    private function responses(): array
    {
        $error = [
            'description' => 'Error',
            'content' => [
                'application/json' => [
                    'schema' => ['$ref' => '#/components/schemas/Error'],
                ],
            ],
        ];

        return [
            '200' => ['description' => 'Success'],
            '201' => ['description' => 'Created'],
            '400' => ['description' => 'Invalid request'],
            '401' => ['description' => 'Authentication required'],
            '403' => ['description' => 'Access denied'],
            '404' => ['description' => 'Not found'],
            '409' => ['description' => 'Conflict'],
            '422' => [
                'description' => 'Validation failed',
                'content' => [
                    'application/json' => [
                        'schema' => ['$ref' => '#/components/schemas/Error'],
                    ],
                ],
            ],
            'default' => $error,
        ];
    }

    /** @return list<array<string, list<string>>> */
    private function security(RouteAuth $auth): array
    {
        return match ($auth) {
            RouteAuth::Public => [],
            RouteAuth::Board => [['boardAuth' => []]],
            default => [['bearerAuth' => []]],
        };
    }

    private function role(RouteAuth $auth): ?string
    {
        return match ($auth) {
            RouteAuth::Admin => 'admin',
            RouteAuth::Manager => 'manager',
            RouteAuth::Member => 'member',
            default => null,
        };
    }

    /** @return list<array{name: string}> */
    private function tags(): array
    {
        $names = [];
        foreach ($this->routes as $route) {
            $names[$route->tag()] = true;
        }
        ksort($names);

        return array_map(static fn(string $name): array => ['name' => $name], array_keys($names));
    }
}
