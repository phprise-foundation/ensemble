<?php

declare(strict_types=1);

namespace App\Interface\Http\Security;

use App\Application\Security\CreateCredential;
use App\Application\Security\CredentialChange;
use App\Application\Security\CredentialDraft;
use App\Application\Security\CredentialInput;
use App\Application\Security\DeleteCredential;
use App\Application\Security\ListCredentials;
use App\Application\Security\ReadCredential;
use App\Application\Security\ReadCurrentUser;
use App\Application\Security\RotateCredential;
use App\Domain\Security\CredentialAddress;
use App\Domain\Security\CredentialReference;
use App\Domain\Security\CredentialScopeType;
use App\Interface\Http\BearerToken;
use App\Interface\Http\JsonResponder;
use App\Interface\Http\Tenancy\JsonBody;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final readonly class SecretController
{
    public function __construct(
        private ReadCurrentUser $currentUser,
        private ListCredentials $listCredentials,
        private CreateCredential $createCredential,
        private ReadCredential $readCredential,
        private RotateCredential $rotateCredential,
        private DeleteCredential $deleteCredential,
        private SecretPresenter $presenter,
        private JsonResponder $responder,
    ) {
    }

    public function list(ServerRequestInterface $request, CredentialAddress $address): ResponseInterface
    {
        return $this->respondList($request, $address);
    }

    public function create(ServerRequestInterface $request, CredentialAddress $address): ResponseInterface
    {
        return $this->respondCreate($request, $address);
    }

    public function show(ServerRequestInterface $request, CredentialReference $reference): ResponseInterface
    {
        return $this->respondShow($request, $reference);
    }

    public function rotate(ServerRequestInterface $request, CredentialReference $reference): ResponseInterface
    {
        return $this->respondRotate($request, $reference);
    }

    public function delete(ServerRequestInterface $request, CredentialReference $reference): ResponseInterface
    {
        return $this->respondDelete($request, $reference);
    }

    public function repositoryList(ServerRequestInterface $request, CredentialAddress $address): ResponseInterface
    {
        return $this->respondList($request, $address);
    }

    public function repositoryCreate(ServerRequestInterface $request, CredentialAddress $address): ResponseInterface
    {
        return $this->respondCreate($request, $address);
    }

    public function repositoryShow(ServerRequestInterface $request, CredentialReference $reference): ResponseInterface
    {
        return $this->respondShow($request, $reference);
    }

    public function repositoryRotate(ServerRequestInterface $request, CredentialReference $reference): ResponseInterface
    {
        return $this->respondRotate($request, $reference);
    }

    public function repositoryDelete(ServerRequestInterface $request, CredentialReference $reference): ResponseInterface
    {
        return $this->respondDelete($request, $reference);
    }

    public function issueList(ServerRequestInterface $request, CredentialAddress $address): ResponseInterface
    {
        return $this->respondList($request, $address);
    }

    public function issueCreate(ServerRequestInterface $request, CredentialAddress $address): ResponseInterface
    {
        return $this->respondCreate($request, $address);
    }

    public function issueShow(ServerRequestInterface $request, CredentialReference $reference): ResponseInterface
    {
        return $this->respondShow($request, $reference);
    }

    public function issueRotate(ServerRequestInterface $request, CredentialReference $reference): ResponseInterface
    {
        return $this->respondRotate($request, $reference);
    }

    public function issueDelete(ServerRequestInterface $request, CredentialReference $reference): ResponseInterface
    {
        return $this->respondDelete($request, $reference);
    }

    private function respondList(ServerRequestInterface $request, CredentialAddress $address): ResponseInterface
    {
        $user = $this->currentUser->execute(BearerToken::fromRequest($request));
        $credentials = $this->listCredentials->execute($user, $address);

        return $this->responder->respond([
            $this->collectionKey($address) => $this->presenter->presentMany($credentials),
        ]);
    }

    private function respondCreate(ServerRequestInterface $request, CredentialAddress $address): ResponseInterface
    {
        $user = $this->currentUser->execute(BearerToken::fromRequest($request));
        $body = JsonBody::from($request);
        $draft = new CredentialDraft(
            $address,
            new CredentialInput(JsonBody::string($body, 'name') ?? '', JsonBody::string($body, 'value') ?? ''),
        );
        $credential = $this->createCredential->execute($user, $draft);

        return $this->responder->respond([
            $this->itemKey($address) => $this->presenter->present($credential),
        ], 201);
    }

    private function respondShow(ServerRequestInterface $request, CredentialReference $reference): ResponseInterface
    {
        $user = $this->currentUser->execute(BearerToken::fromRequest($request));

        return $this->responder->respond([
            $this->itemKey($reference->address()) => $this->presenter->present(
                $this->readCredential->execute($user, $reference),
            ),
        ]);
    }

    private function respondRotate(ServerRequestInterface $request, CredentialReference $reference): ResponseInterface
    {
        $user = $this->currentUser->execute(BearerToken::fromRequest($request));
        $body = JsonBody::from($request);
        $change = new CredentialChange($reference, JsonBody::string($body, 'value') ?? '');

        return $this->responder->respond([
            $this->itemKey($reference->address()) => $this->presenter->present(
                $this->rotateCredential->execute($user, $change),
            ),
        ]);
    }

    private function respondDelete(ServerRequestInterface $request, CredentialReference $reference): ResponseInterface
    {
        $user = $this->currentUser->execute(BearerToken::fromRequest($request));
        $this->deleteCredential->execute($user, $reference);

        return $this->responder->respond(['deleted' => true]);
    }

    private function collectionKey(CredentialAddress $address): string
    {
        return $this->isWorkspace($address) ? 'secrets' : 'credentials';
    }

    private function itemKey(CredentialAddress $address): string
    {
        return $this->isWorkspace($address) ? 'secret' : 'credential';
    }

    private function isWorkspace(CredentialAddress $address): bool
    {
        return $address->scope()->type() === CredentialScopeType::Workspace;
    }
}
