<?php

declare(strict_types=1);

namespace App\Dto\Request;

use App\Validator\Patterns;
use App\Validator\Phone;
use Symfony\Component\Validator\Constraints as Assert;

/** Onboarding: új vállalkozás szolgáltatásokkal, (opcionálisan) munkatársakkal. Legalább EGY szolgáltatás kötelező. */
final class CreateBusinessRequest
{
    /**
     * @param list<BusinessServiceRow>|null $services
     * @param list<BusinessStaffRow>|null   $staff
     */
    public function __construct(
        #[Assert\NotBlank] #[Assert\Length(max: 255)]
        public ?string $name = null,
        #[Assert\Length(max: 20)] #[Phone]
        public ?string $phone = null,
        #[Assert\Length(max: 255)]
        public ?string $address = null,
        #[Assert\Length(max: 100)]
        public ?string $city = null,
        #[Assert\NotNull(message: 'A mező megadása kötelező.')] #[Assert\Choice(choices: Patterns::TIMEZONES, message: 'A mező értéke érvénytelen.')]
        public ?string $timezone = null,
        #[Assert\NotNull(message: 'A mező megadása kötelező.')]
        public ?bool $isSolo = null,
        #[Assert\NotEmpty] #[Assert\Valid]
        public ?array $services = null,
        #[Assert\Valid]
        public ?array $staff = null,
    ) {
    }
}
