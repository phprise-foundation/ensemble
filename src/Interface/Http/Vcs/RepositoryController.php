<?php

declare(strict_types=1);

namespace App\Interface\Http\Vcs;

use App\Application\Security\CredentialInput;
use App\Application\Security\ListCredentials;
use App\Application\Security\ReadCurrentUser;
use App\Application\Vcs\CreateRepository;
use App\Application\Vcs\DeleteRepository;
use App\Application\Vcs\ListRepositories;
use App\Application\Vcs\ProbeRepository;
use App\Application\Vcs\ReadRepository;
use App\Application\Vcs\UpdateRepository;
use App\Domain\Exception\ValidationException;
use App\Domain\Security\CredentialAddress;
use App\Domain\Security\CredentialId;
use App\Domain\Tenancy\WorkspaceId;
use App\Domain\Vcs\GitRepositoryId;
use App\Domain\Vcs\PrivacyMode;
use App\Domain\Vcs\Provider;
use App\Interface\Http\BearerToken;
use App\Interface\Http\JsonResponder;
use App\Interface\Http\Security\SecretPresenter;
use App\Interface\Http\Tenancy\JsonBody;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final readonly class RepositoryController
{
    public function __construct(
        private ReadCurrentUser $currentUser,
        private ListRepositories $listRepositories,
        private CreateRepository $createRepository,
        private ReadRepository $readRepository,
        private UpdateRepository $updateRepository,
        private DeleteRepository $deleteRepository,
        private ProbeRepository $probeRepository,
        private ListCredentials $listCredentials,
        private RepositoryPresenter $presenter,
        private SecretPresenter $secretPresenter,
        private JsonResponder $responder,
    ) {
    }

    public function list(ServerRequestInterface $request, WorkspaceId $workspaceId): ResponseInterface
    {
        $user = $this->currentUser->execute(BearerToken::fromRequest($request));

        return $this->responder->respond([
            'repositories' => $this->presenter->presentMany($this->listRepositories->execute($user, $workspaceId)),
        ]);
    }

    public function create(ServerRequestInterface $request, WorkspaceId $workspaceId): ResponseInterface
    {
        $user = $this->currentUser->execute(BearerToken::fromRequest($request));
        $body = JsonBody::from($request);
        $repository = $this->createRepository->execute(
            $user,
            $workspaceId,
            JsonBody::string($body, 'name') ?? '',
            Provider::fromString(JsonBody::string($body, 'provider') ?? ''),
            JsonBody::string($body, 'url') ?? '',
            JsonBody::string($body, 'baseBranch') ?? 'main',
            $this->secretIdFrom($body),
            $this->credentialsFrom($body),
            $this->privacyModeFrom($body) ?? PrivacyMode::Default,
        );
        $address = CredentialAddress::source($workspaceId, $repository->id());
        $credentials = $this->listCredentials->execute($user, $address);

        return $this->responder->respond([
            'repository' => $this->presenter->present($repository),
            'credentials' => $this->secretPresenter->presentMany($credentials),
        ], 201);
    }

    public function probe(ServerRequestInterface $request, WorkspaceId $workspaceId): ResponseInterface
    {
        $user = $this->currentUser->execute(BearerToken::fromRequest($request));
        $body = JsonBody::from($request);
        $result = $this->probeRepository->execute(
            $user,
            $workspaceId,
            JsonBody::string($body, 'url') ?? '',
            Provider::fromString(JsonBody::string($body, 'provider') ?? ''),
            $this->secretIdFrom($body),
        );

        return $this->responder->respond([
            'ok' => $result->ok(),
            'message' => $result->message(),
        ]);
    }

    public function show(
        ServerRequestInterface $request,
        WorkspaceId $workspaceId,
        GitRepositoryId $id,
    ): ResponseInterface {
        $user = $this->currentUser->execute(BearerToken::fromRequest($request));

        return $this->responder->respond([
            'repository' => $this->presenter->present($this->readRepository->execute($user, $workspaceId, $id)),
        ]);
    }

    public function update(
        ServerRequestInterface $request,
        WorkspaceId $workspaceId,
        GitRepositoryId $id,
    ): ResponseInterface {
        $user = $this->currentUser->execute(BearerToken::fromRequest($request));
        $body = JsonBody::from($request);

        return $this->responder->respond([
            'repository' => $this->presenter->present($this->updateRepository->execute(
                $user,
                $workspaceId,
                $id,
                JsonBody::string($body, 'name'),
                JsonBody::string($body, 'url'),
                JsonBody::string($body, 'baseBranch'),
                $this->secretIdFrom($body),
                array_key_exists('secretId', $body),
                $this->privacyModeFrom($body),
            )),
        ]);
    }

    public function delete(
        ServerRequestInterface $request,
        WorkspaceId $workspaceId,
        GitRepositoryId $id,
    ): ResponseInterface {
        $user = $this->currentUser->execute(BearerToken::fromRequest($request));
        $this->deleteRepository->execute($user, $workspaceId, $id);

        return $this->responder->respond(['deleted' => true]);
    }

    /** @param array<array-key, mixed> $body */
    private function secretIdFrom(array $body): ?CredentialId
    {
        $value = JsonBody::string($body, 'secretId');

        return $value === null || $value === '' ? null : new CredentialId($value);
    }

    /** @param array<array-key, mixed> $body */
    private function privacyModeFrom(array $body): ?PrivacyMode
    {
        if (! array_key_exists('privacyMode', $body)) {
            return null;
        }

        $value = $body['privacyMode'];
        if (! is_string($value)) {
            throw new ValidationException('privacyMode', 'Privacy mode must be default or anonymous.');
        }

        return PrivacyMode::fromString($value);
    }

    /**
     * @param array<array-key, mixed> $body
     * @return list<CredentialInput>
     */
    private function credentialsFrom(array $body): array
    {
        $value = $body['credentials'] ?? $body['sourceCredentials'] ?? $body['secrets'] ?? null;
        if ($value === null) {
            return [];
        }
        if (!is_array($value)) {
            throw new ValidationException('credentials', 'Credentials must be a list of name and value pairs.');
        }

        $inputs = [];
        foreach (array_values($value) as $item) {
            if (!is_array($item)) {
                throw new ValidationException('credentials', 'Credentials must be a list of name and value pairs.');
            }
            $inputs[] = $this->credentialInput($item);
        }

        return $inputs;
    }

    /** @param array<array-key, mixed> $item */
    private function credentialInput(array $item): CredentialInput
    {
        $name = $item['name'] ?? null;
        $value = $item['value'] ?? $item['secret'] ?? null;
        if (!is_string($name) || !is_string($value)) {
            throw new ValidationException('credentials', 'Credentials must be a list of name and value pairs.');
        }

        return new CredentialInput($name, $value);
    }
}
