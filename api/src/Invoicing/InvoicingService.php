<?php

declare(strict_types=1);

namespace App\Invoicing;

use App\Business\BusinessNotifications;
use App\Mail\EmailFormat;
use App\Subscription\Plans;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * Egyetlen belépési pont a számla / nyugta-kiállításhoz: ezen megy át MINDEN hívó – a fizetéskor automatikusan induló bizonylatok
 * és a vállalkozó kézi gombjai is. Itt él a sztornó, a PDF-letöltés és a NAV-állapot. A szolgáltatót (Billingo / Számlázz.hu) a
 * vállalkozás beállítása adja; a már kiállított bizonylaton a saját szolgáltatója marad. Itt élnek a bérlet- és termékeladás-bizonylatok
 * és a beváltáskor számlázott többcélú utalvány is.
 */
final class InvoicingService
{
    public function __construct(
        private readonly InvoicingRepository $repo,
        private readonly BillingoClient $billingo,
        private readonly SzamlazzHuClient $szamlazz,
        private readonly BusinessNotifications $notifications,
        private readonly Plans $plans,
        private readonly Connection $db,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
    ) {
    }

    /** A vállalkozás sora a visszafejtett számlázó-kulcsokkal (csak szerver-oldali használatra). @return array<string, mixed>|null */
    public function business(int $businessId): ?array
    {
        return $this->repo->business($businessId);
    }

    /** Be van-e kapcsolva, benne van-e a csomagban, és be van-e állítva a szolgáltató. @param array<string, mixed> $business */
    public function isReady(array $business): bool
    {
        return (bool) $business['billingo_enabled'] && $this->plans->hasFeature((int) $business['id'], 'own_invoicing') && self::providerConfigured($business);
    }

    /**
     * Automatikus bizonylatolás: a számlázás kész, a vállalkozás nem kézi módot választott, és az online fizetés be van kapcsolva.
     *
     * @param array<string, mixed> $business
     */
    public function isAuto(array $business): bool
    {
        return (bool) $business['online_payments_enabled'] && $business['invoice_mode'] !== 'manual' && $this->isReady($business);
    }

    /** A vállalkozás számlázó-szolgáltatója: billingo | szamlazzhu. @param array<string, mixed> $business */
    public static function providerName(array $business): string
    {
        return ($business['invoice_provider'] ?? '') === 'szamlazzhu' ? 'szamlazzhu' : 'billingo';
    }

    /** Be van-e állítva a (megadott, alapból a vállalkozás) szolgáltató: Billingo kulcs + tömb, ill. Számlázz.hu Agent kulcs. @param array<string, mixed> $business */
    public static function providerConfigured(array $business, ?string $provider = null): bool
    {
        $provider ??= self::providerName($business);
        if ($provider === 'szamlazzhu') {
            return ($business['szamlazzhu_agent_key'] ?? '') !== '';
        }

        return ($business['billingo_api_key'] ?? '') !== '' && (int) ($business['billingo_block_id'] ?? 0) !== 0;
    }

    /**
     * Mennyiről kell még bizonylat. Bérletes foglalásnál az alapszolgáltatásról a bérlet vásárlásakor már készült bizonylat,
     * itt csak a kiegészítők ára (kivéve a beváltáskor számlázott, többcélú utalványt: ott a teljes ár).
     *
     * @param array<string, mixed> $appointment
     */
    public function remainingInvoiceableAmount(array $appointment): int
    {
        $invoiceable = $appointment['customer_pass_id'] !== null && !$this->isVoucherInvoicedOnRedemption($appointment) ? (int) ($appointment['addons_price_huf'] ?? 0) : (int) ($appointment['total_price_huf'] ?? 0);

        return max(0, $invoiceable - $this->repo->activeSum((int) $appointment['id']));
    }

    /**
     * Bizonylat egy foglaláshoz a MOST elszámolandó összegről – a foglaláskor fizetett előleg, VAGY a helyszínen kiegyenlített
     * hátralék: mindkettőről KÜLÖN bizonylat megy ki. Azt, hogy előleg (van még hátralék) vagy végleges, a foglaláson eddig
     * kiállított (nem sztornózott) bizonylatok összege dönti el. Foglalásonként zárolva fut.
     *
     * @param ?string $kind receipt / invoice – kézi kiállításnál a tulajdonos választhat; null = a vállalkozás bizonylattípusa
     *
     * @return array<string, mixed>|null null, ha nincs beállítva / nincs mit számlázni (ez NEM hiba) – külső API-hibánál kivétel
     */
    public function issueForAppointment(int $appointmentId, int $requestedAmount, string $paymentMethod, ?int $paymentId, ?string $kind = null): ?array
    {
        return $this->db->transactional(function () use ($appointmentId, $requestedAmount, $paymentMethod, $paymentId, $kind): ?array {
            $appointment = $this->db->fetchAssociative('SELECT * FROM appointments WHERE id = ? FOR UPDATE', [$appointmentId]);
            $business = $appointment === false ? null : $this->repo->business((int) $appointment['business_id']);
            if ($appointment === false || $business === null || !$this->isReady($business) || $requestedAmount <= 0) {
                return null;
            }
            $customer = $appointment['customer_id'] === null ? null : $this->repo->customer((int) $appointment['customer_id']);
            if ($customer === null) {
                $this->logger->warning('Számlázás: foglaláshoz nincs vevő, bizonylat kihagyva (foglalás #{id}).', ['id' => $appointmentId]);

                return null;
            }
            if ($paymentId !== null && $this->repo->existsActiveForPayment($appointmentId, $paymentId)) {
                return null;
            }
            $remaining = $this->remainingInvoiceableAmount($appointment);
            if ($remaining <= 0) {
                return null;
            }
            $amount = min($requestedAmount, $remaining);
            $deposit = $amount < $remaining;
            $receipt = in_array($kind, ['receipt', 'invoice'], true) ? $kind === 'receipt' : $business['document_type'] === 'receipt';
            $earlier = $this->repo->activeForAppointment($appointmentId);
            $hadEarlier = array_sum(array_map(static fn (array $i) => (int) $i['amount_huf'], $earlier)) > 0;
            $role = $deposit ? 'deposit' : ($hadEarlier ? 'final' : 'full');
            $provider = self::providerName($business);
            $advances = !$receipt && $role === 'final'
                ? array_values(array_filter($earlier, static fn (array $i) => $i['role'] === 'deposit' && $i['kind'] === 'invoice' && $i['provider'] === $provider))
                : [];
            $advanceIds = array_values(array_filter(array_map(static fn (array $i) => $i['external_id'] === null ? null : (int) $i['external_id'], $advances)));
            $advanceNumbers = array_values(array_filter(array_map(static fn (array $i) => ($i['number'] ?? '') === '' ? null : (string) $i['number'], $advances)));
            $finalOfAdvance = !$deposit && ($provider === 'szamlazzhu' ? $advanceNumbers !== [] : $advanceIds !== []);
            $service = $appointment['service_id'] === null ? null : $this->repo->serviceName((int) $appointment['service_id']);
            $itemName = ($service ?? 'Szolgáltatás') . ' (' . (new \DateTimeImmutable($appointment['starts_at']))->format('Y.m.d. H:i') . ')'
                . ($deposit ? ' – előleg' : (!$finalOfAdvance && $hadEarlier ? ' – hátralék' : ''));

            $result = $this->create($business, $receipt ? 'receipt' : 'invoice', $customer, [[
                'name' => $itemName, 'quantity' => 1, 'gross_unit_price_huf' => $finalOfAdvance ? (int) ($appointment['total_price_huf'] ?? 0) : $amount, 'unit' => 'alkalom', 'vat' => null,
            ]], $paymentMethod, $deposit, $advanceIds, $advanceNumbers);

            $stamp = $this->stamp();
            $id = $this->repo->insertAppointmentInvoice([
                'appointment_id' => $appointmentId, 'payment_id' => $paymentId, 'kind' => $receipt ? 'receipt' : 'invoice', 'role' => $role,
                'payment_method' => $paymentMethod, 'amount_huf' => $amount, 'provider' => $provider,
                'external_id' => $result['document_id'], 'number' => $result['number'] === '' ? null : $result['number'],
            ], $stamp);
            $this->db->update('appointments', [
                'billingo_document_id' => $result['document_id'], 'billingo_invoice_number' => $result['number'] === '' ? null : $result['number'], 'updated_at' => $stamp,
            ], ['id' => $appointmentId]);

            $label = $receipt ? 'Nyugta' : ($role === 'deposit' ? 'Előlegszámla' : ($role === 'final' && $advances !== [] ? 'Végszámla' : 'Számla'));
            $this->notifications->notify(
                (int) $business['id'],
                'invoice_issued',
                $label . ' kiállítva' . ($result['number'] !== '' ? ' (' . $result['number'] . ')' : '') . ' – ' . $customer['name'] . ', ' . EmailFormat::number($amount) . ' Ft',
                '/business/' . $business['id'] . '/appointments/' . $appointmentId,
            );

            return $this->repo->findAppointmentInvoice($id);
        });
    }

    /**
     * Szabad (foglaláshoz nem kötött) számla vagy nyugta – a vállalkozó állítja össze a tételeket. EXPLICIT felhasználói akció,
     * ezért hibát dob, ha a számlázás nincs beállítva.
     *
     * @param array<string, mixed>       $business
     * @param array<string, mixed>       $customer
     * @param list<array<string, mixed>> $items    name, qty, unit_price_huf, vat
     * @param ?string                    $paidWith már kifizetett tétel fizetési módja
     *
     * @return array<string, mixed>
     */
    public function issueStandalone(array $business, array $customer, array $items, int $totalHuf, ?string $paidWith, ?int $dueDays = null): array
    {
        if (!$this->isReady($business)) {
            throw new InvoiceProviderException('A számlázás nincs beállítva ennél a vállalkozásnál.');
        }
        $receipt = $business['document_type'] === 'receipt';
        $now = $this->clock->now();
        $paid = $paidWith !== null || $receipt;
        $result = $this->create($business, $receipt ? 'receipt' : 'invoice', $customer, array_map(static fn (array $i) => [
            'name' => $i['name'], 'quantity' => $i['qty'], 'gross_unit_price_huf' => $i['unit_price_huf'], 'unit' => 'db', 'vat' => $i['vat'] ?? null,
        ], $items), $paid ? ($paidWith ?? 'cash') : null, false, [], []);

        $terms = (int) ($business['payment_terms_days'] ?? 0);
        $id = $this->repo->insertStandalone([
            'business_id' => $business['id'], 'customer_id' => $customer['id'], 'items' => json_encode($items, JSON_UNESCAPED_UNICODE), 'total_huf' => $totalHuf,
            'provider' => self::providerName($business), 'external_id' => $result['document_id'] === null ? null : (string) $result['document_id'], 'number' => $result['number'] === '' ? null : $result['number'],
            'kind' => $receipt ? 'receipt' : 'invoice', 'issued_at' => $now->format('Y-m-d H:i:s'),
            'paid_at' => $paid ? $now->format('Y-m-d H:i:s') : null, 'payment_method' => $paid ? $paidWith : null,
            // Kintlévőség: a nyugtát a helyszínen fizetik, a számlának alapértelmezett fizetési határideje van.
            'due_date' => $paid ? null : $now->modify('+' . ($dueDays ?? ($terms === 0 ? 8 : $terms)) . ' days')->format('Y-m-d'),
        ], $this->stamp());
        $this->notifications->notify(
            (int) $business['id'],
            'invoice_issued',
            ($receipt ? 'Nyugta' : 'Számla') . ' kiállítva' . ($result['number'] !== '' ? ' (' . $result['number'] . ')' : '') . ' – ' . $customer['name'] . ', ' . EmailFormat::number($totalHuf) . ' Ft',
            '/business/' . $business['id'] . '/invoices',
        );

        return $this->repo->findStandalone((int) $business['id'], $id) ?? [];
    }

    /**
     * Egy pénztári tételhez tartozó bizonylat(ok) sztornózása (a tétel törlésekor). Igaz, ha volt mit sztornózni.
     *
     * @param array<string, mixed> $payment
     */
    public function cancelDocumentsForPayment(array $payment, ?string $reason = null): bool
    {
        $cancelled = false;
        if ($payment['appointment_id'] !== null) {
            foreach ($this->repo->activeForAppointment((int) $payment['appointment_id']) as $invoice) {
                if ($invoice['payment_id'] !== null && (int) $invoice['payment_id'] === (int) $payment['id']) {
                    $this->cancelAppointmentInvoice($invoice, $reason);
                    $cancelled = true;
                }
            }
        }
        if ($payment['standalone_invoice_id'] !== null) {
            $invoice = $this->repo->findStandalone((int) $payment['business_id'], (int) $payment['standalone_invoice_id']);
            if ($invoice !== null && $invoice['cancelled_at'] === null) {
                $this->cancelStandalone($invoice, $reason);
                $cancelled = true;
            }
        }

        return $cancelled;
    }

    /**
     * „Egyéb bevétel bizonylattal” a Pénztárból: egy tételes, már kifizetett önálló bizonylat.
     *
     * @return array<string, mixed>
     */
    public function issueOtherIncome(int $businessId, string $customerName, ?string $customerEmail, string $description, int $amountHuf, ?string $vat, string $method): array
    {
        $business = $this->repo->business($businessId) ?? throw new InvoiceProviderException('A vállalkozás nem található.');
        $customer = $this->repo->resolveCustomer(trim($customerName) === '' ? 'Magánszemély' : $customerName, $customerEmail, $this->stamp());

        return $this->issueStandalone($business, $customer, [['name' => $description, 'qty' => 1.0, 'unit_price_huf' => $amountHuf, 'vat' => $vat]], $amountHuf, $method);
    }

    /**
     * Többcélú utalvánnyal (voucher_vat_mode = on_redemption) fedezett foglalás: az eladáskor nem készült ÁFÁ-s bizonylat, ezért
     * beváltáskor teljes áron számlázandó.
     *
     * @param array<string, mixed> $appointment
     */
    public function isVoucherInvoicedOnRedemption(array $appointment): bool
    {
        if ($appointment['customer_pass_id'] === null) {
            return false;
        }
        if ($this->db->fetchOne('SELECT voucher_vat_mode FROM businesses WHERE id = ?', [$appointment['business_id']]) !== 'on_redemption') {
            return false;
        }

        return $this->db->fetchOne('SELECT t.kind FROM customer_passes p JOIN pass_types t ON t.id = p.pass_type_id WHERE p.id = ?', [$appointment['customer_pass_id']]) === 'voucher';
    }

    /** Többcélú utalvány, amit a vállalkozás a beváltáskor számláz (eladáskor nincs bizonylat). @param array<string, mixed> $business @param array<string, mixed>|null $type */
    public static function passInvoicedOnRedemption(array $business, ?array $type): bool
    {
        return ($business['voucher_vat_mode'] ?? '') === 'on_redemption' && $type !== null && $type['kind'] === 'voucher';
    }

    /**
     * Bizonylat egy megvásárolt bérlethez / utalványhoz – mindig csak EGY lehet (a vásárlás egy körben, teljes összegben történik).
     * Többcélú utalványnál (on_redemption) eladáskor nem készül bizonylat – a beváltott szolgáltatást számlázzuk.
     *
     * @return array{document_id: ?int, number: string}|null null, ha nincs mit / hova számlázni; külső API-hibánál kivétel
     */
    public function issueForPass(int $passId, int $amountHuf, string $paymentMethod): ?array
    {
        $pass = $this->db->fetchAssociative('SELECT * FROM customer_passes WHERE id = ?', [$passId]);
        if ($pass === false) {
            return null;
        }
        // A fizetési mód a listákhoz akkor is kell, ha bizonylat nem készül.
        if (($pass['payment_method'] ?? '') === '') {
            $this->db->update('customer_passes', ['payment_method' => $paymentMethod, 'updated_at' => $this->stamp()], ['id' => $passId]);
        }
        $business = $this->repo->business((int) $pass['business_id']);
        $type = $this->db->fetchAssociative('SELECT * FROM pass_types WHERE id = ?', [$pass['pass_type_id']]) ?: null;
        if ($business === null || !$this->isReady($business) || $amountHuf <= 0 || self::passInvoicedOnRedemption($business, $type)) {
            return null;
        }

        return $this->db->transactional(function () use ($passId, $amountHuf, $paymentMethod, $business, $type): ?array {
            $fresh = $this->db->fetchAssociative('SELECT * FROM customer_passes WHERE id = ? FOR UPDATE', [$passId]);
            if ($fresh === false || $fresh['billingo_document_id'] !== null || ($fresh['billingo_invoice_number'] ?? '') !== '') {
                return null; // már kiállítva
            }
            $customer = $this->resolvePassCustomer($fresh);
            $provider = self::providerName($business);
            $receipt = $business['document_type'] === 'receipt';
            $result = $this->create($business, $receipt ? 'receipt' : 'invoice', $customer, [[
                'name' => $type['name'] ?? 'Bérlet/utalvány', 'quantity' => 1, 'gross_unit_price_huf' => $amountHuf, 'unit' => 'alkalom', 'vat' => null,
            ]], $paymentMethod, false, [], []);

            $this->db->update('customer_passes', [
                'billingo_document_id' => $result['document_id'], 'billingo_invoice_number' => $result['number'] === '' ? null : $result['number'],
                'invoice_provider' => $provider, 'invoice_kind' => $receipt ? 'receipt' : 'invoice', 'updated_at' => $this->stamp(),
            ], ['id' => $passId]);
            $this->notifications->notify(
                (int) $business['id'],
                'invoice_issued',
                ($receipt ? 'Nyugta' : 'Számla') . ' kiállítva' . ($result['number'] !== '' ? ' (' . $result['number'] . ')' : '') . ' – ' . ($type['name'] ?? '') . ', ' . EmailFormat::number($amountHuf) . ' Ft',
                '/business/' . $business['id'] . '/passes',
            );

            return $result;
        });
    }

    /**
     * A bérlethez nincs mindig Customer-rekord (a vásárló csak e-mailt ad): itt keressük / hozzuk létre, és hozzárendeljük.
     *
     * @param array<string, mixed> $pass
     *
     * @return array<string, mixed>
     */
    private function resolvePassCustomer(array $pass): array
    {
        if ($pass['customer_id'] !== null) {
            $existing = $this->repo->customer((int) $pass['customer_id']);
            if ($existing !== null) {
                return $existing;
            }
        }
        $email = (string) $pass['purchaser_email'];
        $customer = $this->repo->resolveCustomer($email, $email, $this->stamp());
        $this->db->update('customer_passes', ['customer_id' => $customer['id'], 'updated_at' => $this->stamp()], ['id' => $pass['id']]);

        return $customer;
    }

    /**
     * Bizonylat egy helyszínen rögzített termékeladáshoz – egy körben, teljes összegben. Csendben kilép, ha az eladáshoz nincs vevő:
     * a helyszíni eladás nem kötelez vevő rögzítésére, csak ha bizonylatot is akar.
     *
     * @return array{document_id: ?int, number: string}|null
     */
    public function issueForSale(int $saleId, int $amountHuf, string $paymentMethod): ?array
    {
        $sale = $this->db->fetchAssociative('SELECT * FROM product_sales WHERE id = ?', [$saleId]);
        if ($sale === false) {
            return null;
        }
        if (($sale['payment_method'] ?? '') === '') {
            $this->db->update('product_sales', ['payment_method' => $paymentMethod, 'updated_at' => $this->stamp()], ['id' => $saleId]);
        }
        $business = $this->repo->business((int) $sale['business_id']);
        $customer = $sale['customer_id'] === null ? null : $this->repo->customer((int) $sale['customer_id']);
        if ($business === null || !$this->isReady($business) || $amountHuf <= 0 || $customer === null) {
            return null;
        }

        return $this->db->transactional(function () use ($saleId, $amountHuf, $paymentMethod, $business, $customer): ?array {
            $fresh = $this->db->fetchAssociative('SELECT * FROM product_sales WHERE id = ? FOR UPDATE', [$saleId]);
            if ($fresh === false || $fresh['billingo_document_id'] !== null || ($fresh['billingo_invoice_number'] ?? '') !== '') {
                return null; // már kiállítva
            }
            $product = $this->db->fetchAssociative('SELECT * FROM products WHERE id = ?', [$fresh['product_id']]) ?: null;
            $provider = self::providerName($business);
            $receipt = $business['document_type'] === 'receipt';
            $itemName = ($product['name'] ?? 'Termék') . ((int) $fresh['quantity'] > 1 ? ' (' . $fresh['quantity'] . ' db)' : '');
            $result = $this->create($business, $receipt ? 'receipt' : 'invoice', $customer, [[
                'name' => $itemName, 'quantity' => 1, 'gross_unit_price_huf' => $amountHuf, 'unit' => 'alkalom', 'vat' => $product['vat'] ?? null,
            ]], $paymentMethod, false, [], []);

            $this->db->update('product_sales', [
                'billingo_document_id' => $result['document_id'], 'billingo_invoice_number' => $result['number'] === '' ? null : $result['number'],
                'invoice_provider' => $provider, 'invoice_kind' => $receipt ? 'receipt' : 'invoice', 'updated_at' => $this->stamp(),
            ], ['id' => $saleId]);
            $this->notifications->notify(
                (int) $business['id'],
                'invoice_issued',
                ($receipt ? 'Nyugta' : 'Számla') . ' kiállítva' . ($result['number'] !== '' ? ' (' . $result['number'] . ')' : '') . ' – ' . ($product['name'] ?? '') . ', ' . EmailFormat::number($amountHuf) . ' Ft',
                '/business/' . $business['id'] . '/products',
            );

            return $result;
        });
    }

    /** Bérlet-bizonylat sztornózása. @param array<string, mixed> $pass */
    public function cancelPassDocument(array $pass, ?string $reason = null): void
    {
        $this->cancelItemDocument('customer_passes', $pass, $reason);
    }

    /** Termékeladás-bizonylat sztornózása. @param array<string, mixed> $sale */
    public function cancelSaleDocument(array $sale, ?string $reason = null): void
    {
        $this->cancelItemDocument('product_sales', $sale, $reason);
    }

    /** @param array<string, mixed> $row */
    private function cancelItemDocument(string $table, array $row, ?string $reason): void
    {
        if ($row['invoice_cancelled_at'] !== null || (($row['billingo_invoice_number'] ?? '') === '' && $row['billingo_document_id'] === null)) {
            return;
        }
        $business = $this->repo->business((int) $row['business_id']) ?? throw new InvoiceProviderException('A vállalkozás nem található.');
        $provider = $row['invoice_provider'] ?? self::providerName($business);
        $kind = $row['invoice_kind'] ?? ($business['document_type'] === 'receipt' ? 'receipt' : 'invoice');
        $result = $this->cancelWithProvider($business, $provider, $kind, $row['billingo_document_id'] === null ? null : (int) $row['billingo_document_id'], $row['billingo_invoice_number']);
        $this->db->update($table, ['invoice_cancelled_at' => $this->stamp(), 'invoice_cancel_number' => $result['number'] === '' ? null : $result['number'], 'updated_at' => $this->stamp()], ['id' => $row['id']]);
        $this->notifyCancelled((int) $business['id'], $row['billingo_invoice_number'], $reason, '/business/' . $business['id'] . '/invoices?tab=auto');
    }

    /** Foglalás-bizonylat sztornózása. Már sztornózottnál nem csinál semmit. @param array<string, mixed> $invoice */
    public function cancelAppointmentInvoice(array $invoice, ?string $reason = null): void
    {
        if ($invoice['cancelled_at'] !== null) {
            return;
        }
        $appointment = $this->db->fetchAssociative('SELECT * FROM appointments WHERE id = ?', [$invoice['appointment_id']]);
        $business = $appointment === false ? null : $this->repo->business((int) $appointment['business_id']);
        if ($business === null) {
            throw new InvoiceProviderException('A foglalás vállalkozása nem található.');
        }
        $result = $this->cancelWithProvider($business, $invoice['provider'] ?? null, (string) $invoice['kind'], $invoice['external_id'] === null ? null : (int) $invoice['external_id'], $invoice['number']);
        $this->repo->updateAppointmentInvoice((int) $invoice['id'], ['cancelled_at' => $this->stamp(), 'cancel_number' => $result['number'] === '' ? null : $result['number']], $this->stamp());
        $this->notifyCancelled((int) $business['id'], $invoice['number'], $reason, '/business/' . $business['id'] . '/appointments/' . $invoice['appointment_id']);
    }

    /** A foglalás összes érvényes bizonylatának sztornózása (visszatérítés). A végszámlát az előlegszámla ELŐTT. */
    public function cancelAllForAppointment(int $appointmentId, ?string $reason = null): int
    {
        $invoices = $this->repo->activeForAppointment($appointmentId);
        usort($invoices, static fn (array $a, array $b) => ($a['role'] === 'deposit' ? 1 : 0) <=> ($b['role'] === 'deposit' ? 1 : 0));
        foreach ($invoices as $invoice) {
            $this->cancelAppointmentInvoice($invoice, $reason);
        }

        return count($invoices);
    }

    /** @param array<string, mixed> $invoice */
    public function cancelStandalone(array $invoice, ?string $reason = null): void
    {
        if ($invoice['cancelled_at'] !== null) {
            return;
        }
        $business = $this->repo->business((int) $invoice['business_id']) ?? throw new InvoiceProviderException('A vállalkozás nem található.');
        $result = $this->cancelWithProvider($business, $invoice['provider'] ?? null, (string) ($invoice['kind'] ?? 'invoice'), ctype_digit((string) $invoice['external_id']) ? (int) $invoice['external_id'] : null, $invoice['number']);
        $this->repo->updateStandalone((int) $invoice['id'], ['cancelled_at' => $this->stamp(), 'cancel_number' => $result['number'] === '' ? null : $result['number']], $this->stamp());
        $this->notifyCancelled((int) $business['id'], $invoice['number'], $reason, '/business/' . $business['id'] . '/invoices');
    }

    /**
     * A bizonylat letöltése: a Billingo nyilvános linkje (átirányítunk rá), a Számlázz.hu-nál maga a PDF (nincs nyilvános link).
     *
     * @param array<string, mixed> $business
     *
     * @return array{url: ?string, content: ?string, file_name: string}
     */
    public function documentFile(array $business, ?string $provider, string $kind, ?int $externalId, ?string $number): array
    {
        $provider ??= 'billingo';
        $fileName = (preg_replace('/[^A-Za-z0-9._-]+/', '-', ($number ?? '') !== '' ? (string) $number : 'bizonylat') ?? 'bizonylat') . '.pdf';
        if (!self::providerConfigured($business, $provider)) {
            throw new InvoiceProviderException('A bizonylatot kiállító számlázó nincs beállítva.');
        }
        if ($provider === 'szamlazzhu') {
            if (($number ?? '') === '') {
                throw new InvoiceProviderException('A bizonylatnak nincs sorszáma.');
            }

            return ['url' => null, 'content' => $this->szamlazz->pdf($business, $kind, (string) $number), 'file_name' => $fileName];
        }
        if ($externalId === null) {
            throw new InvoiceProviderException('A bizonylatnak nincs Billingo-azonosítója.');
        }

        return ['url' => $this->billingo->publicUrl($business, $externalId), 'content' => null, 'file_name' => $fileName];
    }

    /**
     * A bizonylat NAV (Online Számla) beküldési állapota. Csak a Billingo ad lekérdezhető állapotot; null = nem támogatott.
     *
     * @param array<string, mixed> $business
     *
     * @return array{status: ?string, transaction_id: ?string, messages: list<string>}|null
     */
    public function navStatus(array $business, ?string $provider, ?int $externalId): ?array
    {
        if (($provider ?? 'billingo') !== 'billingo') {
            return null;
        }
        if (!self::providerConfigured($business, 'billingo')) {
            throw new InvoiceProviderException('A bizonylatot kiállító számlázó (Billingo) nincs beállítva.');
        }
        if ($externalId === null) {
            throw new InvoiceProviderException('A bizonylatnak nincs Billingo-azonosítója.');
        }

        return $this->billingo->onlineSzamlaStatus($business, $externalId);
    }

    /**
     * Sztornó a bizonylat szolgáltatójánál. Billingónál az azonosító, Számlázz.hu-nál a sorszám kell.
     *
     * @param array<string, mixed> $business
     *
     * @return array{document_id: ?int, number: string}
     */
    private function cancelWithProvider(array $business, ?string $provider, string $kind, ?int $externalId, ?string $number): array
    {
        $provider ??= 'billingo';
        if (!self::providerConfigured($business, $provider)) {
            throw new InvoiceProviderException('A bizonylatot kiállító számlázó (' . ($provider === 'szamlazzhu' ? 'Számlázz.hu' : 'Billingo') . ') nincs beállítva – a sztornóhoz szükség van a kulcsára.');
        }
        if ($provider === 'szamlazzhu') {
            if (($number ?? '') === '') {
                throw new InvoiceProviderException('A bizonylatnak nincs sorszáma, ezért nem sztornózható automatikusan.');
            }

            return $this->szamlazz->cancel($business, $kind, (string) $number);
        }
        if ($externalId === null) {
            throw new InvoiceProviderException('A bizonylatnak nincs Billingo-azonosítója, ezért nem sztornózható automatikusan.');
        }

        return $this->billingo->cancel($business, $externalId);
    }

    /**
     * A bizonylat kiállítása a Billingóban: a vevő (partner) megkeresése / létrehozása, majd a dokumentum.
     *
     * @param array<string, mixed>       $business
     * @param array<string, mixed>       $customer
     * @param list<array<string, mixed>> $lines
     * @param list<int>                  $advanceIds     Billingo: az előlegszámlák azonosítói
     * @param list<string>               $advanceNumbers Számlázz.hu: az előlegszámlák sorszámai
     *
     * @return array{document_id: ?int, number: string}
     */
    private function create(array $business, string $kind, array $customer, array $lines, ?string $paidWith, bool $deposit, array $advanceIds, array $advanceNumbers): array
    {
        $businessId = (int) $business['id'];
        $profile = $this->repo->profile($businessId, (int) $customer['id']);
        $email = ($profile['billing_email'] ?? '') !== '' ? $profile['billing_email'] : $customer['email'];
        $document = [
            'name' => $customer['name'], 'email' => $email, 'phone' => $customer['phone'],
            'post_code' => $profile['billing_post_code'] ?? null, 'city' => $profile['billing_city'] ?? null,
            'address' => $profile['billing_address'] ?? null, 'tax_number' => $profile['billing_tax_number'] ?? null,
        ];
        if (self::providerName($business) === 'szamlazzhu') {
            // A Számlázz.hu-nál nincs külön partner: a vevő adatai a bizonylaton mennek.
            return $this->szamlazz->create([
                'business' => $business, 'kind' => $kind, 'customer' => $document, 'lines' => $lines, 'paid_with' => $paidWith,
                'deposit' => $deposit, 'advance_numbers' => $advanceNumbers, 'comment' => 'Kalenda',
            ]);
        }
        $partnerId = $this->repo->partnerId($businessId, (int) $customer['id']);
        if ($partnerId === null) {
            $partnerId = $this->billingo->createPartner((string) $business['billingo_api_key'], $document);
            $this->repo->savePartnerId($businessId, (int) $customer['id'], $partnerId, $this->stamp());
        }

        return $this->billingo->create([
            'business' => $business, 'kind' => $kind, 'customer' => $document, 'lines' => $lines, 'paid_with' => $paidWith,
            'deposit' => $deposit, 'advance_document_ids' => $advanceIds,
        ], $partnerId);
    }

    private function notifyCancelled(int $businessId, ?string $number, ?string $reason, string $url): void
    {
        $this->notifications->notify($businessId, 'invoice_cancelled', 'Bizonylat sztornózva' . ($number ? ' (' . $number . ')' : '') . ($reason ? ' – ' . $reason : ''), $url);
    }

    private function stamp(): string
    {
        return $this->clock->now()->format('Y-m-d H:i:s');
    }
}
