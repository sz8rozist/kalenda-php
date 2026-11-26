<?php

declare(strict_types=1);

namespace App\Booking;

/**
 * A foglalás státusza megváltozott (a Java AppointmentStatusHandler-ek helyett). A későbbi fázisok iratkoznak fel rá:
 * várólista-ajánlat lemondáskor, bérlet-visszaállítás, hűségpont-jóváírás teljesítéskor, készletfogyás, utalvány-számla.
 */
final class AppointmentStatusChanged
{
    public function __construct(
        public readonly int $appointmentId,
        public readonly string $oldStatus,
        public readonly string $newStatus,
    ) {
    }
}
