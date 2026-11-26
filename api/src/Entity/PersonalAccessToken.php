<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\PersonalAccessTokenRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** A Laravel Sanctum `personal_access_tokens` táblája (mobil bearer tokenek, ügyfélfiók-tokenek). */
#[ORM\Entity(repositoryClass: PersonalAccessTokenRepository::class)]
#[ORM\Table(name: 'personal_access_tokens')]
class PersonalAccessToken
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::BIGINT, options: ['unsigned' => true])]
    private ?int $id = null;

    #[ORM\Column(name: 'tokenable_type', length: 255)]
    private string $tokenableType;

    #[ORM\Column(name: 'tokenable_id', type: Types::BIGINT, options: ['unsigned' => true])]
    private int $tokenableId;

    #[ORM\Column(type: Types::TEXT)]
    private string $name;

    /** A token SHA-256 hash-e (hex). */
    #[ORM\Column(length: 64, unique: true)]
    private string $token;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $abilities = null;

    #[ORM\Column(name: 'last_used_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $lastUsedAt = null;

    #[ORM\Column(name: 'expires_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $expiresAt = null;

    #[ORM\Column(name: 'created_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\Column(name: 'updated_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $updatedAt = null;

    /** @param list<string> $abilities */
    public function __construct(
        string $tokenableType,
        int $tokenableId,
        string $name,
        string $tokenHash,
        array $abilities,
        ?\DateTimeImmutable $expiresAt,
        \DateTimeImmutable $now,
    ) {
        $this->tokenableType = $tokenableType;
        $this->tokenableId = $tokenableId;
        $this->name = $name;
        $this->token = $tokenHash;
        $this->abilities = json_encode($abilities, JSON_THROW_ON_ERROR);
        $this->expiresAt = $expiresAt;
        $this->createdAt = $now;
        $this->updatedAt = $now;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTokenableType(): string
    {
        return $this->tokenableType;
    }

    public function getTokenableId(): int
    {
        return $this->tokenableId;
    }

    public function getToken(): string
    {
        return $this->token;
    }

    public function getExpiresAt(): ?\DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function getLastUsedAt(): ?\DateTimeImmutable
    {
        return $this->lastUsedAt;
    }

    public function touch(\DateTimeImmutable $now): void
    {
        $this->lastUsedAt = $now;
    }
}
