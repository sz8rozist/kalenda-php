<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\UserRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\EquatableInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/** A `users` tábla (Laravel-örökség): bejelentkezés, vállalkozó, munkatárs, admin. */
#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: 'users')]
class User implements UserInterface, PasswordAuthenticatedUserInterface, EquatableInterface
{
    /** A Sanctum `tokenable_type` értéke a felhasználó-tokeneknél. */
    public const MORPH_TYPE = 'App\\Models\\User';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::BIGINT, options: ['unsigned' => true])]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    private string $name = '';

    #[ORM\Column(length: 255, unique: true)]
    private string $email = '';

    #[ORM\Column(name: 'is_admin', type: Types::BOOLEAN)]
    private bool $isAdmin = false;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $phone = null;

    #[ORM\Column(length: 255)]
    private string $language = 'hu';

    #[ORM\Column(name: 'email_verified_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $emailVerifiedAt = null;

    #[ORM\Column(length: 255)]
    private string $password = '';

    #[ORM\Column(name: 'remember_token', length: 100, nullable: true)]
    private ?string $rememberToken = null;

    #[ORM\Column(name: 'created_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\Column(name: 'updated_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $updatedAt = null;

    /** A session-ből visszaállított példány bélyege (a teljes remember_token nem kerül a session-be). */
    private ?string $sessionStamp = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function setEmail(string $email): static
    {
        $this->email = $email;

        return $this;
    }

    public function isAdmin(): bool
    {
        return $this->isAdmin;
    }

    public function setIsAdmin(bool $isAdmin): static
    {
        $this->isAdmin = $isAdmin;

        return $this;
    }

    public function getPhone(): ?string
    {
        return $this->phone;
    }

    public function getLanguage(): string
    {
        return $this->language;
    }

    public function getEmailVerifiedAt(): ?\DateTimeImmutable
    {
        return $this->emailVerifiedAt;
    }

    public function setEmailVerifiedAt(?\DateTimeImmutable $at): static
    {
        $this->emailVerifiedAt = $at;

        return $this;
    }

    public function getPassword(): string
    {
        return $this->password;
    }

    public function setPassword(string $password): static
    {
        $this->password = $password;

        return $this;
    }

    public function getRememberToken(): ?string
    {
        return $this->rememberToken;
    }

    public function setRememberToken(?string $token): static
    {
        $this->rememberToken = $token;

        return $this;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(?\DateTimeImmutable $at): static
    {
        $this->createdAt = $at;

        return $this;
    }

    public function getUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function setUpdatedAt(?\DateTimeImmutable $at): static
    {
        $this->updatedAt = $at;

        return $this;
    }

    public function getUserIdentifier(): string
    {
        return $this->email;
    }

    /** @return list<string> */
    public function getRoles(): array
    {
        return $this->isAdmin ? ['ROLE_USER', 'ROLE_ADMIN'] : ['ROLE_USER'];
    }

    /**
     * A session érvényességi bélyege: a remember_token hash-e. Jelszó-visszaállításkor a token újragenerálódik,
     * így a meglévő webes bejelentkezések megszűnnek (jelszó-módosításkor nem – ott a jelenlegi marad).
     */
    public function stamp(): string
    {
        return $this->sessionStamp ?? substr(hash('sha256', $this->rememberToken ?? ''), 0, 16);
    }

    public function isEqualTo(UserInterface $user): bool
    {
        return $user instanceof self && $user->id === $this->id && $user->stamp() === $this->stamp();
    }

    public function eraseCredentials(): void
    {
    }

    /** @return array<string, mixed> */
    public function __serialize(): array
    {
        return ['id' => $this->id, 'email' => $this->email, 'stamp' => $this->stamp()];
    }

    /** @param array<string, mixed> $data */
    public function __unserialize(array $data): void
    {
        $this->id = $data['id'];
        $this->email = $data['email'];
        $this->sessionStamp = $data['stamp'];
    }
}
