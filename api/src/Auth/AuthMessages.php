<?php

declare(strict_types=1);

namespace App\Auth;

/** A Laravel lang/hu/auth.php és passwords.php szövegei. */
final class AuthMessages
{
    public const FAILED = 'A megadott adatok nem egyeznek a nyilvántartásunkban szereplőkkel.';
    public const THROTTLE = 'Túl sok bejelentkezési kísérlet. Kérjük, próbáld újra :seconds másodperc múlva.';
    public const PASSWORD_RESET = 'A jelszavad megváltoztatva!';
    public const RESET_LINK_SENT = 'Elküldtük emailben a jelszó-visszaállító linket!';
    public const RESET_THROTTLED = 'Kérjük, várj néhány másodpercet, mielőtt újra próbálkozol.';
    public const RESET_INVALID_TOKEN = 'Ez a jelszó-visszaállító token érvénytelen.';
    public const RESET_INVALID_USER = 'Nem található felhasználó ezzel az email címmel.';
    public const DEVICE_NAME_REQUIRED = 'Session nélküli (pl. mobil) kliensnél a device_name kötelező – erre a készülékre adunk ki tokent.';
    public const REGISTRATION_IN_USE = 'Ehhez a fiókhoz már tartozik vállalkozás – ez itt nem törölhető.';
    public const EMAIL_TAKEN = 'Ez az email cím már foglalt.';
    public const WRONG_PASSWORD = 'A jelszó helytelen.';
}
