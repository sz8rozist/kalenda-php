<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\PasswordResetTokenRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Elfelejtett jelszó (Laravel PasswordBroker tábla): e-mailenként egy rekord, bcrypt-elt token, létrehozás ideje –
 * így az átállás előtt kiküldött linkek is működnek.
 */
#[ORM\Entity(repositoryClass: PasswordResetTokenRepository::class)]
#[ORM\Table(name: 'password_reset_tokens')]
class PasswordResetToken
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(length: 255)]
        private string $email,
        #[ORM\Column(length: 255)]
        private string $token,
        #[ORM\Column(name: 'created_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
        private ?\DateTimeImmutable $createdAt,
    ) {
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function getToken(): string
    {
        return $this->token;
    }

    public function replaceToken(string $hashedToken, \DateTimeImmutable $createdAt): void
    {
        $this->token = $hashedToken;
        $this->createdAt = $createdAt;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }
}
