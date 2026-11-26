<?php

declare(strict_types=1);

namespace App\Invoicing;

/**
 * A Billingo OnlineSzamlaStatusEnum értékeinek emberi olvasatra fordítása a bizonylat NAV-állapotához. A szint: success (a NAV-nál
 * van), pending (úton / feldolgozás alatt), info (nem kell / nincs beküldés), warning, error.
 */
final class NavStatusDescriber
{
    /**
     * @param array{status: ?string, transaction_id: ?string, messages: list<string>} $status
     *
     * @return array<string, mixed>
     */
    public static function present(array $status): array
    {
        [$label, $level] = self::describe($status['status']);

        return ['supported' => true, 'status' => $status['status'], 'label' => $label, 'level' => $level, 'messages' => $status['messages'], 'transaction_id' => $status['transaction_id']];
    }

    /** @return array<string, mixed> */
    public static function unsupported(string $reason): array
    {
        return ['supported' => false, 'status' => null, 'label' => $reason, 'level' => 'info', 'messages' => [], 'transaction_id' => null];
    }

    /** @return array{0: string, 1: string} felirat, szint */
    private static function describe(?string $status): array
    {
        if ($status === null || $status === '') {
            return ['A NAV-állapot még nem érhető el', 'pending'];
        }

        return match ($status) {
            'done' => ['A NAV-nak sikeresen továbbítva', 'success'],
            'validation_ok' => ['A NAV elfogadta az adatokat', 'success'],
            'saved', 'received', 'started', 'sent', 'processing', 'kobak_processing' => ['Beküldés folyamatban a NAV felé', 'pending'],
            'not_checked' => ['A NAV-beküldés még nem ellenőrzött', 'pending'],
            'under_tax_limit' => ['Az ÁFA-tartalom a NAV-adatszolgáltatási limit alatt van – nincs beküldés', 'info'],
            'no_send_by_user' => ['A bizonylat beküldését kikapcsoltad a Billingóban', 'info'],
            'no_online_szamla_settings' => ['A Billingóban nincs beállítva az Online Számla (NAV) kapcsolat – a bizonylat nem került beküldésre', 'error'],
            'nav_warn' => ['A NAV figyelmeztetéssel fogadta el', 'warning'],
            'technical_error', 'send_failed', 'aborted' => ['A NAV-beküldés sikertelen – a Billingóban újraküldhető', 'error'],
            default => ['A NAV hibát jelzett: ' . str_replace('_', ' ', $status), 'error'],
        };
    }
}
