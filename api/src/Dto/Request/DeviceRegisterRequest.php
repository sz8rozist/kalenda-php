<?php

declare(strict_types=1);

namespace App\Dto\Request;

use Symfony\Component\Validator\Constraints as Assert;

/** Az eszköz push-tokenjének regisztrálása (FCM-token) – belépés után és token-frissüléskor. */
final class DeviceRegisterRequest
{
    public function __construct(
        #[Assert\NotBlank(message: 'A mező megadása kötelező.')] #[Assert\Length(max: 512, maxMessage: 'A mező mérete legfeljebb {{ limit }} karakter lehet.')]
        public ?string $pushToken = null,
        #[Assert\NotBlank(message: 'A mező megadása kötelező.')] #[Assert\Choice(choices: ['ios', 'android'], message: 'A mező értéke érvénytelen.')]
        public ?string $platform = null,
        #[Assert\Length(max: 10, maxMessage: 'A mező mérete legfeljebb {{ limit }} karakter lehet.')]
        public ?string $locale = null,
        #[Assert\Length(max: 20, maxMessage: 'A mező mérete legfeljebb {{ limit }} karakter lehet.')]
        public ?string $appVersion = null,
    ) {
    }
}
