<?php

declare(strict_types=1);

namespace App\Auth;

use App\Dto\Request\DeleteAccountRequest;
use App\Dto\Request\UpdatePasswordRequest;
use App\Dto\Request\UpdateProfileRequest;
use App\Entity\User;
use App\Http\ApiException;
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

/** A bejelentkezett felhasználó saját fiókja: profil, jelszó, törlés. */
final class AccountService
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
        private readonly MeBuilder $me,
        private readonly UserAccounts $accounts,
        private readonly ClockInterface $clock,
    ) {
    }

    /** @return array<string, mixed> */
    public function show(): array
    {
        return $this->me->build($this->currentUser->user());
    }

    /** @return array<string, mixed> */
    public function update(UpdateProfileRequest $dto): array
    {
        $user = $this->currentUser->user();
        $email = $dto->email === null ? null : strtolower($dto->email);
        if ($email !== null && $this->users->emailTaken($email, $user->getId())) {
            throw ApiException::field('email', AuthMessages::EMAIL_TAKEN);
        }

        $changed = false;
        if ($dto->name !== null && $dto->name !== $user->getName()) {
            $user->setName($dto->name);
            $changed = true;
        }
        if ($email !== null && $email !== $user->getEmail()) {
            $user->setEmail($email)->setEmailVerifiedAt(null);
            $changed = true;
        }
        if ($changed) {
            $user->setUpdatedAt(\DateTimeImmutable::createFromInterface($this->clock->now()));
            $this->em->flush();
        }

        return $this->me->build($user);
    }

    public function updatePassword(UpdatePasswordRequest $dto): void
    {
        $user = $this->currentUser->user();
        $this->requirePassword($user, (string) $dto->currentPassword, 'current_password');

        $user->setPassword($this->hasher->hashPassword($user, (string) $dto->password));
        $user->setUpdatedAt(\DateTimeImmutable::createFromInterface($this->clock->now()));
        $this->em->flush();

        // A többi készülék tokenje érvénytelen lesz – a jelenlegi marad.
        $this->tokens->deleteForUser((int) $user->getId(), $this->currentUser->tokenId());
    }

    public function delete(DeleteAccountRequest $dto, Request $request): void
    {
        $this->requirePassword($this->currentUser->user(), (string) $dto->password, 'password');
        $this->deleteAccount($request);
    }

    /**
     * Megszakított regisztráció: a varázsló elhagyásakor jelszó nélkül törölhető a fiók – de csak amíg nincs hozzá
     * vállalkozás. Használatban lévő fiókot csak a DELETE /me törölhet, jelszóval.
     */
    public function cancelRegistration(Request $request): void
    {
        $userId = (int) $this->currentUser->user()->getId();
        $inUse = $this->db->fetchOne('SELECT 1 FROM businesses WHERE user_id = ? LIMIT 1', [$userId])
            || $this->db->fetchOne('SELECT 1 FROM staff WHERE user_id = ? LIMIT 1', [$userId]);
        if ($inUse) {
            throw ApiException::forbidden(AuthMessages::REGISTRATION_IN_USE);
        }
        $this->deleteAccount($request);
    }

    private function requirePassword(User $user, string $password, string $field): void
    {
        if (!$this->hasher->isPasswordValid($user, $password)) {
            throw ApiException::field($field, AuthMessages::WRONG_PASSWORD);
        }
    }

    private function deleteAccount(Request $request): void
    {
        $userId = (int) $this->currentUser->user()->getId();
        if ($this->frontend->isFrontend($request)) {
            $this->session->signOut($request);
        }
        $this->em->clear();
        $this->accounts->delete($userId);
    }
}
