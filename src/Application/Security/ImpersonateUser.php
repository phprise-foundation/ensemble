<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Domain\Contract\Tenancy\PasswordHasher;
use App\Domain\Contract\Tenancy\SessionRepository;
use App\Domain\Contract\Tenancy\TokenGenerator;
use App\Domain\Contract\Tenancy\UserRepository;
use App\Domain\Exception\AuthenticationFailedException;
use App\Domain\Exception\ValidationException;
use App\Domain\Security\PlainPassword;
use App\Domain\Security\Session;
use App\Domain\Security\SessionTokenHash;
use App\Domain\Tenancy\Login;
use DateTimeImmutable;

final readonly class ImpersonateUser
{
    private const SESSION_HOURS = 8;

    public function __construct(
        private UserRepository $users,
        private SessionRepository $sessions,
        private PasswordHasher $hasher,
        private TokenGenerator $tokens,
    ) {
    }

    public function execute(string $value, PlainPassword $password): AuthenticatedSession
    {
        [$targetLogin, $adminLogin] = $this->split($value);
        $admin = $this->users->findByLogin($adminLogin);
        if ($admin === null || !$admin->isAdmin() || !$this->hasher->verify($password, $admin->passwordHash())) {
            throw AuthenticationFailedException::invalidCredentials();
        }
        $target = $this->users->findByLogin($targetLogin) ?? throw AuthenticationFailedException::invalidCredentials();
        $now = new DateTimeImmutable();
        $this->sessions->deleteExpired($now);
        $token = $this->tokens->generate();
        $this->sessions->add(new Session(
            SessionTokenHash::fromToken($token),
            $target->id(),
            new DateTimeImmutable('+' . self::SESSION_HOURS . ' hours'),
            $now,
            $admin->id(),
        ));

        return new AuthenticatedSession($token, $target);
    }

    /** @return array{Login, Login} */
    private function split(string $value): array
    {
        if (preg_match('/^([^\/]+)\/([^\/]+)$/', $value, $matches) !== 1) {
            throw new ValidationException('login', 'Impersonation login must use <user_login>/<admin_login>.');
        }
        /** @var array{0: string, 1: string, 2: string} $matches */
        return [new Login($matches[1]), new Login($matches[2])];
    }
}
