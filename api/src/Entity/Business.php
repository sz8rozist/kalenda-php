<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\BusinessRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

/**
 * A `businesses` tábla. Átmenetileg csak az eddig átírt modulok oszlopait képezi le (a többi a későbbi fázisokban
 * bővül: számlázás, hűség, foglalási oldal…) – az Doctrine csak a leképezett oszlopokat írja, a többi az adatbázis alapértéke.
 */
#[ORM\Entity(repositoryClass: BusinessRepository::class)]
#[ORM\Table(name: 'businesses')]
class Business
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::BIGINT, options: ['unsigned' => true])]
    private ?int $id = null;

    #[ORM\Column(length: 36, options: ['fixed' => true, 'charset' => 'ascii'])]
    private string $uuid;

    #[ORM\Column(name: 'user_id', type: Types::BIGINT, options: ['unsigned' => true])]
    private int $userId;

    #[ORM\Column(length: 255)]
    private string $name;

    #[ORM\Column(length: 255, unique: true)]
    private string $slug;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    #[ORM\Column(length: 255)]
    private string $email;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $phone = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $address = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $city = null;

    #[ORM\Column(length: 255)]
    private string $timezone = 'Europe/Budapest';

    #[ORM\Column(name: 'is_active', type: Types::BOOLEAN)]
    private bool $isActive = true;

    #[ORM\Column(name: 'is_solo', type: Types::BOOLEAN)]
    private bool $isSolo = true;

    #[ORM\Column(name: 'group_sessions_enabled', type: Types::BOOLEAN)]
    private bool $groupSessionsEnabled = false;

    #[ORM\Column(name: 'rentals_enabled', type: Types::BOOLEAN)]
    private bool $rentalsEnabled = false;

    #[ORM\Column(name: 'document_type', length: 255)]
    private string $documentType = 'invoice';

    #[ORM\Column(name: 'deposit_type', length: 10)]
    private string $depositType = 'none';

    #[ORM\Column(name: 'deposit_percentage', type: Types::SMALLINT, nullable: true)]
    private ?int $depositPercentage = null;

    #[ORM\Column(name: 'refund_cutoff_hours', type: Types::SMALLINT, options: ['unsigned' => true])]
    private int $refundCutoffHours = 24;

    #[ORM\Column(name: 'stripe_account_id', length: 255, nullable: true)]
    private ?string $stripeAccountId = null;

    #[ORM\Column(name: 'stripe_charges_enabled', type: Types::BOOLEAN)]
    private bool $stripeChargesEnabled = false;

    #[ORM\Column(name: 'cancellation_deadline_hours', type: Types::SMALLINT, options: ['unsigned' => true])]
    private int $cancellationDeadlineHours = 24;

    #[ORM\Column(name: 'allow_customer_reschedule', type: Types::BOOLEAN)]
    private bool $allowCustomerReschedule = true;

    #[ORM\Column(name: 'no_show_threshold', type: Types::SMALLINT, nullable: true)]
    private ?int $noShowThreshold = null;

    #[ORM\Column(name: 'no_show_deposit_percentage', type: Types::SMALLINT, options: ['unsigned' => true])]
    private int $noShowDepositPercentage = 50;

    #[ORM\Column(name: 'online_payments_enabled', type: Types::BOOLEAN)]
    private bool $onlinePaymentsEnabled = true;

    #[ORM\Column(name: 'created_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\Column(name: 'updated_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $updatedAt = null;

    public function __construct(int $userId, string $name, string $slug, string $email, \DateTimeImmutable $now)
    {
        $this->uuid = Uuid::v4()->toRfc4122();
        $this->userId = $userId;
        $this->name = $name;
        $this->slug = $slug;
        $this->email = $email;
        $this->createdAt = $now;
        $this->updatedAt = $now;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUserId(): int
    {
        return $this->userId;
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

    public function getSlug(): string
    {
        return $this->slug;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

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

    public function getPhone(): ?string
    {
        return $this->phone;
    }

    public function setPhone(?string $phone): static
    {
        $this->phone = $phone;

        return $this;
    }

    public function getAddress(): ?string
    {
        return $this->address;
    }

    public function setAddress(?string $address): static
    {
        $this->address = $address;

        return $this;
    }

    public function getCity(): ?string
    {
        return $this->city;
    }

    public function setCity(?string $city): static
    {
        $this->city = $city;

        return $this;
    }

    public function getTimezone(): string
    {
        return $this->timezone;
    }

    public function setTimezone(string $timezone): static
    {
        $this->timezone = $timezone;

        return $this;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function isSolo(): bool
    {
        return $this->isSolo;
    }

    public function setSolo(bool $solo): static
    {
        $this->isSolo = $solo;

        return $this;
    }

    public function isGroupSessionsEnabled(): bool
    {
        return $this->groupSessionsEnabled;
    }

    public function isRentalsEnabled(): bool
    {
        return $this->rentalsEnabled;
    }

    public function getDocumentType(): string
    {
        return $this->documentType;
    }

    public function getDepositType(): string
    {
        return $this->depositType;
    }

    public function getDepositPercentage(): ?int
    {
        return $this->depositPercentage;
    }

    public function getRefundCutoffHours(): int
    {
        return $this->refundCutoffHours;
    }

    public function getStripeAccountId(): ?string
    {
        return $this->stripeAccountId;
    }

    public function isStripeChargesEnabled(): bool
    {
        return $this->stripeChargesEnabled;
    }

    public function getCancellationDeadlineHours(): int
    {
        return $this->cancellationDeadlineHours;
    }

    public function setCancellationDeadlineHours(int $hours): static
    {
        $this->cancellationDeadlineHours = $hours;

        return $this;
    }

    public function isAllowCustomerReschedule(): bool
    {
        return $this->allowCustomerReschedule;
    }

    public function setAllowCustomerReschedule(bool $allow): static
    {
        $this->allowCustomerReschedule = $allow;

        return $this;
    }

    public function getNoShowThreshold(): ?int
    {
        return $this->noShowThreshold;
    }

    public function setNoShowThreshold(?int $threshold): static
    {
        $this->noShowThreshold = $threshold;

        return $this;
    }

    public function getNoShowDepositPercentage(): int
    {
        return $this->noShowDepositPercentage;
    }

    public function setNoShowDepositPercentage(int $percentage): static
    {
        $this->noShowDepositPercentage = $percentage;

        return $this;
    }

    /** A vállalkozó saját kapcsolója (a globális platform-kapcsolót a mapper veszi figyelembe). */
    public function isOnlinePaymentsSelfEnabled(): bool
    {
        return $this->onlinePaymentsEnabled;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function touch(\DateTimeImmutable $now): void
    {
        $this->updatedAt = $now;
    }
}
