<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\BusinessHourRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

/** Heti nyitvatartás egy napja (0 = vasárnap … 6 = szombat). */
#[ORM\Entity(repositoryClass: BusinessHourRepository::class)]
#[ORM\Table(name: 'business_hours')]
class BusinessHour
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::BIGINT, options: ['unsigned' => true])]
    private ?int $id = null;

    #[ORM\Column(length: 36, options: ['fixed' => true, 'charset' => 'ascii'])]
    private string $uuid;

    #[ORM\Column(name: 'open_at', type: Types::STRING, length: 8)]
    private string $openAt = '00:00:00';

    #[ORM\Column(name: 'close_at', type: Types::STRING, length: 8)]
    private string $closeAt = '00:00:00';

    #[ORM\Column(name: 'is_closed', type: Types::BOOLEAN)]
    private bool $isClosed = false;

    #[ORM\Column(name: 'created_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'updated_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $updatedAt;

    public function __construct(
        #[ORM\Column(name: 'business_id', type: Types::BIGINT, options: ['unsigned' => true])]
        private int $businessId,
        #[ORM\Column(name: 'day_of_week', type: Types::INTEGER)]
        private int $dayOfWeek,
        \DateTimeImmutable $now,
    ) {
        $this->uuid = Uuid::v4()->toRfc4122();
        $this->createdAt = $now;
        $this->updatedAt = $now;
    }

    public function getBusinessId(): int
    {
        return $this->businessId;
    }

    public function getDayOfWeek(): int
    {
        return $this->dayOfWeek;
    }

    /** "ÓÓ:PP:MM" (adatbázis `time` oszlop). */
    public function getOpenAt(): string
    {
        return $this->openAt;
    }

    public function getCloseAt(): string
    {
        return $this->closeAt;
    }

    public function isClosed(): bool
    {
        return $this->isClosed;
    }

    public function set(string $openAt, string $closeAt, bool $closed, \DateTimeImmutable $now): void
    {
        $this->openAt = $openAt;
        $this->closeAt = $closeAt;
        $this->isClosed = $closed;
        $this->updatedAt = $now;
    }
}
