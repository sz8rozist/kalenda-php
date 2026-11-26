<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\PersonalAccessToken;
use App\Entity\User;
use App\Repository\PersonalAccessTokenRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * A mobil kliens bearer tokenjei – a Laravel Sanctum formátumában és tábláján (personal_access_tokens),
 * így a már kiadott tokenek az átállás után is érvényesek:
 * `{id}|kalenda_{40 véletlen karakter}{crc32b}`; tárolva a "|" utáni rész SHA-256-ja.
 */
final class AccessTokens
{
    public const CUSTOMER_TYPE = 'App\\Models\\Customer';

    private const PREFIX = 'kalenda_';
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';

    public function __construct(
        private readonly PersonalAccessTokenRepository $tokens,
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
    ) {
    }

    /** Új token a felhasználónak; a visszaadott szöveget csak most látjuk. */
    public function createForUser(User $user, string $name): string
    {
        return $this->create(User::MORPH_TYPE, (int) $user->getId(), $name, ['*'], null);
    }

    /**
     * Új token tetszőleges gazdának (pl. ügyfélfiók: Customer, ["customer"], 30 nap).
     *
     * @param list<string> $abilities
     */
    public function create(string $tokenableType, int $tokenableId, string $name, array $abilities, ?\DateTimeImmutable $expiresAt): string
    {
        $entropy = '';
        for ($i = 0; $i < 40; ++$i) {
            $entropy .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }
        $plain = self::PREFIX . $entropy . hash('crc32b', $entropy);

        $token = new PersonalAccessToken(
            $tokenableType,
            $tokenableId,
            $name,
            hash('sha256', $plain),
            $abilities,
            $expiresAt,
            \DateTimeImmutable::createFromInterface($this->clock->now()),
        );
        $this->em->persist($token);
        $this->em->flush();

        return $token->getId() . '|' . $plain;
    }

    /** Sanctum PersonalAccessToken::findToken + érvényesség, a gazda típusától függetlenül. */
    public function find(string $bearer): ?PersonalAccessToken
    {
        $separator = strpos($bearer, '|');
        if ($separator === false) {
            $found = $this->tokens->findByHash(hash('sha256', $bearer));
        } else {
            $id = substr($bearer, 0, $separator);
            if (!ctype_digit($id)) {
                return null;
            }
            $found = $this->tokens->find((int) $id);
            if ($found !== null && !hash_equals($found->getToken(), hash('sha256', substr($bearer, $separator + 1)))) {
                return null;
            }
        }

        if ($found === null) {
            return null;
        }
        $expires = $found->getExpiresAt();
        if ($expires !== null && $expires <= \DateTimeImmutable::createFromInterface($this->clock->now())) {
            return null;
        }

        return $found;
    }

    /** A last_used_at frissítése (Sanctum: legfeljebb percenként). */
    public function touch(PersonalAccessToken $token): void
    {
        $now = \DateTimeImmutable::createFromInterface($this->clock->now());
        $last = $token->getLastUsedAt();
        if ($last === null || $now->getTimestamp() - $last->getTimestamp() >= 60) {
            $token->touch($now);
            $this->em->flush();
        }
    }

    /** A felhasználó tokenjei – opcionálisan egy kivételével. */
    public function deleteForUser(int $userId, ?int $exceptId = null): void
    {
        $this->tokens->deleteForOwner(User::MORPH_TYPE, $userId, $exceptId);
    }

    public function delete(int $tokenId): void
    {
        $this->tokens->deleteById($tokenId);
    }
}
