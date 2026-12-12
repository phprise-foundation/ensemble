<?php

declare(strict_types=1);

namespace App\Interface\Http\Tenancy;

use App\Application\Security\ReadCurrentUser;
use App\Application\Tenancy\WorkspaceGuard;
use App\Interface\Http\Api\OpenApiSpec;
use App\Interface\Http\Api\RouteCatalog;
use App\Interface\Http\BearerToken;
use App\Interface\Http\JsonResponder;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final readonly class OpenApiController
{
    public function __construct(
        private ReadCurrentUser $currentUser,
        private WorkspaceGuard $guard,
        private JsonResponder $responder,
    ) {
    }

    public function show(ServerRequestInterface $request): ResponseInterface
    {
        $actor = $this->currentUser->execute(BearerToken::fromRequest($request));
        $this->guard->assertAdmin($actor);
        $version = getenv('ENSEMBLE_VERSION');
        $version = is_string($version) && $version !== '' ? $version : 'dev';

        return $this->responder->respond(
            (new OpenApiSpec(RouteCatalog::all()))->build($version),
        );
    }
}
