<?php

declare(strict_types=1);

namespace App\Domain\Contract\Security;

use App\Domain\Security\Credential;
use App\Domain\Security\CredentialAddress;
use App\Domain\Security\CredentialId;
use App\Domain\Security\SecretName;
use App\Domain\Vcs\GitRepository;

interface ScopedCredentialRepository
{
    public function add(Credential $credential): void;

    public function update(Credential $credential): void;

    public function delete(Credential $credential): void;

    public function find(CredentialId $id, CredentialAddress $address): ?Credential;

    public function findByName(SecretName $name, CredentialAddress $address): ?Credential;

    public function findForRepository(GitRepository $repository, CredentialId $id): ?Credential;

    /** @return list<Credential> */
    public function all(CredentialAddress $address): array;
}
