<?php

declare(strict_types=1);

namespace App\Auth;

use App\Dto\Request\LoginRequest;
use App\Dto\Request\RegisterRequest;
use App\Entity\User;
use App\Http\ApiException;
use App\Http\LoginAttempts;
use App\Repository\UserRepository;
use App\Security\AccessTokens;
use App\Security\CurrentUser;
use App\Security\FrontendRequests;
use App\Security\WebSession;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Belépés, regisztráció, kilépés. Két kliens-típus, ugyanazokon a végpontokon: a webes felület (stateful, a
 * FRONTEND_URL-ről) cookie-s session-t kap; a mobil app device_name-et küld, és bearer tokent kap.
 */
final class AuthService
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly EntityManagerInterface $em,
        private readonly Connection $db,
        private readonly UserPasswordHasherInterface $hasher,
        private readonly AccessTokens $tokens,
        private readonly WebSession $session,
        private readonly CurrentUser $currentUser,
        private readonly FrontendRequests $frontend,
        private readonly LoginAttempts $attempts,
        private readonly MeBuilder $me,
        private readonly ClockInterface $clock,
    ) {
    }

    /** @return array{user: array<string, mixed>, token: ?string} */
    public function login(LoginRequest $dto, Request $request): array
    {
        $this->requireDeviceName($dto->deviceName, $request);

        $key = strtolower((string) $dto->email) . '|' . $request->getClientIp();
        if ($this->attempts->tooMany($key)) {
            $seconds = $this->attempts->availableIn($key);
            throw ApiException::field('email', str_replace(':seconds', (string) $seconds, AuthMessages::THROTTLE), 429);
        }

        $user = $this->users->findOneByEmail((string) $dto->email);
        if ($user === null || !$this->hasher->isPasswordValid($user, (string) $dto->password)) {
            $this->attempts->hit($key);
            throw ApiException::field('email', AuthMessages::FAILED);
        }
        $this->attempts->clear($key);

        return $this->authenticated($user, $dto->deviceName, (bool) $dto->remember, $request);
    }

    /** @return array{user: array<string, mixed>, token: ?string} */
    public function register(RegisterRequest $dto, Request $request): array
    {
        $this->requireDeviceName($dto->deviceName, $request);

        $email = strtolower((string) $dto->email);
        if ($this->users->emailTaken($email)) {
            throw ApiException::field('email', AuthMessages::EMAIL_TAKEN);
        }

        $now = \DateTimeImmutable::createFromInterface($this->clock->now());
        $user = (new User())
            ->setName((string) $dto->name)
            ->setEmail($email)
            ->setCreatedAt($now)
            ->setUpdatedAt($now);
        $user->setPassword($this->hasher->hashPassword($user, (string) $dto->password));
        $this->em->persist($user);
        $this->em->flush();

        return $this->authenticated($user, $dto->deviceName, false, $request);
    }

    public function logout(Request $request): void
    {
        // Mobil: csak ennek a készüléknek a tokenje szűnik meg.
        $tokenId = $this->currentUser->tokenId();
        if ($tokenId !== null) {
            $this->db->executeStatement('DELETE FROM device_tokens WHERE access_token_id = ?', [$tokenId]);
            $this->tokens->delete($tokenId);
        }
        if ($this->frontend->isFrontend($request)) {
            $this->session->signOut($request);
        }
    }

    /** Session nélküli (mobil) kliensnél a device_name kötelező – erre a készülékre adunk ki tokent. */
    private function requireDeviceName(?string $deviceName, Request $request): void
    {
        if (!$this->frontend->isFrontend($request) && ($deviceName === null || $deviceName === '')) {
            throw ApiException::field('device_name', AuthMessages::DEVICE_NAME_REQUIRED);
        }
    }

    /** @return array{user: array<string, mixed>, token: ?string} */
    private function authenticated(User $user, ?string $deviceName, bool $remember, Request $request): array
    {
        if ($deviceName !== null && $deviceName !== '') {
            return ['user' => $this->me->build($user), 'token' => $this->tokens->createForUser($user, $deviceName)];
        }

        $this->session->signIn($user, $remember, $request);

        return ['user' => $this->me->build($user), 'token' => null];
    }
}
