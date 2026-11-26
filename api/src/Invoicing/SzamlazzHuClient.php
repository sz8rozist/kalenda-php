<?php

declare(strict_types=1);

namespace App\Invoicing;

use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Számlázz.hu Számla Agent kliens. Az API nem JSON/REST: XML-t vár multipart mezőként a `https://www.szamlazz.hu/szamla/`
 * végponton, a válasz is XML (valaszVerzio=2), abból jön a számlaszám vagy a hibaüzenet. Hitelesítés: a vállalkozó Számla Agent
 * kulcsa (titkosítva tároljuk). Külső azonosító nincs, csak sorszám.
 */
final class SzamlazzHuClient
{
    public function __construct(
        private readonly HttpClientInterface $http,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
        #[Autowire('%app.szamlazz_api_base%')] private readonly string $base,
    ) {
    }

    /**
     * Kulcs-ellenőrzés: adószám-lekérdező hívás fix (érvénytelen) adószámmal. Rossz kulcsnál hitelesítési hibát kapunk – számla
     * kiállítása nélkül eldönthető a kulcs érvényessége.
     */
    public function testAgentKey(string $agentKey): void
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<xmltaxpayer xmlns="http://www.szamlazz.hu/xmltaxpayer"><beallitasok><szamlaagentkulcs>' . self::esc($agentKey) . '</szamlaagentkulcs></beallitasok><torzsszam>12345678</torzsszam></xmltaxpayer>';
        $response = $this->post('action-szamla_agent_taxpayer', $xml, 'taxpayer.xml', 20);
        $status = $response->getStatusCode();
        $body = $response->getContent(false);
        if ($status < 200 || $status >= 300) {
            throw new InvoiceProviderException('Nem sikerült elérni a Számlázz.hu-t (HTTP ' . $status . ').');
        }
        if (self::has($body, 'hibas bejelentkez') || self::has($body, 'hibás bejelentkez')
            || (self::has($body, 'agent kulcs') && self::has($body, 'hib'))
            || (str_contains($body, '<funcCode>ERROR</funcCode>') && self::has($body, 'auth'))) {
            throw new InvoiceProviderException('Érvénytelen Számla Agent kulcs.');
        }
    }

    /**
     * Bizonylat kiállítása. A $request: business (visszafejtett kulccsal), kind (invoice|receipt), customer, lines, paid_with, deposit,
     * advance_numbers, comment.
     *
     * @param array<string, mixed> $request
     *
     * @return array{document_id: null, number: string}
     */
    public function create(array $request): array
    {
        $business = $request['business'];
        $key = (string) $business['szamlazzhu_agent_key'];
        $vatDefault = self::mapVat(($business['billingo_vat'] ?? '') !== '' ? (string) $business['billingo_vat'] : 'AAM');
        $items = self::itemsXml($request['lines'], $vatDefault);

        if ($request['kind'] === 'receipt') {
            // A nyugtának nincs vevő-blokkja, se fizetési határideje.
            $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
                . '<xmlnyugtacreate xmlns="http://www.szamlazz.hu/xmlnyugtacreate"><beallitasok><szamlaagentkulcs>' . self::esc($key) . '</szamlaagentkulcs><valaszVerzio>2</valaszVerzio></beallitasok>'
                . '<fejlec><fizmod>' . self::esc(self::paymentMethodLabel($request['paid_with'] ?? 'cash')) . '</fizmod><penznem>HUF</penznem><megjegyzes>Kalenda</megjegyzes></fejlec>'
                . '<tetelek>' . $items . '</tetelek></xmlnyugtacreate>';

            return $this->sendAndParse('action-szamla_agent_nyugta_create', $xml, 'receipt.xml', 'Számlázz.hu hiba (nyugta): ', 'nyugtaszam');
        }

        $customer = $request['customer'];
        $today = $this->today();
        $paid = $request['paid_with'] !== null;
        $deposit = (bool) ($request['deposit'] ?? false);
        // Végszámla: hivatkozás az előlegszámlára. XSD szerinti sorrend: elolegszamla → vegszamla → elolegSzamlaszam.
        $advance = null;
        if (!$deposit) {
            foreach ($request['advance_numbers'] ?? [] as $n) {
                if ($n !== null && $n !== '') {
                    $advance = (string) $n;
                    break;
                }
            }
        }
        $taxNumber = trim((string) ($customer['tax_number'] ?? ''));
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<xmlszamla xmlns="http://www.szamlazz.hu/xmlszamla"><beallitasok><szamlaagentkulcs>' . self::esc($key) . '</szamlaagentkulcs><eszamla>true</eszamla><szamlaLetoltes>false</szamlaLetoltes><valaszVerzio>2</valaszVerzio></beallitasok>'
            . '<fejlec><keltDatum>' . $today . '</keltDatum><teljesitesDatum>' . $today . '</teljesitesDatum><fizetesiHataridoDatum>' . $today . '</fizetesiHataridoDatum>'
            . '<fizmod>' . self::esc($paid ? self::paymentMethodLabel((string) $request['paid_with']) : 'Átutalás') . '</fizmod><penznem>HUF</penznem><szamlaNyelve>hu</szamlaNyelve>'
            . '<megjegyzes>' . self::esc((string) ($request['comment'] ?? 'Kalenda')) . '</megjegyzes>'
            . '<elolegszamla>' . ($deposit ? 'true' : 'false') . '</elolegszamla><vegszamla>' . ($advance !== null ? 'true' : 'false') . '</vegszamla>'
            . ($advance !== null ? '<elolegSzamlaszam>' . self::esc($advance) . '</elolegSzamlaszam>' : '')
            . '<fizetve>' . ($paid ? 'true' : 'false') . '</fizetve></fejlec><elado></elado>'
            . '<vevo><nev>' . self::esc((string) $customer['name']) . '</nev><orszag>Magyarország</orszag><irsz>' . self::esc(self::blankToSpace($customer['post_code'] ?? null)) . '</irsz>'
            . '<telepules>' . self::esc(self::blankToSpace($customer['city'] ?? null)) . '</telepules><cim>' . self::esc(self::blankToSpace($customer['address'] ?? null)) . '</cim>'
            . '<email>' . self::esc((string) ($customer['email'] ?? '')) . '</email>' . ($taxNumber !== '' ? '<adoszam>' . self::esc($taxNumber) . '</adoszam>' : '')
            . '<sendEmail>' . (!empty($business['billingo_auto_send']) ? 'true' : 'false') . '</sendEmail></vevo>'
            . '<tetelek>' . $items . '</tetelek></xmlszamla>';

        return $this->sendAndParse('action-xmlagentxmlszamla', $xml, 'invoice.xml', 'Számlázz.hu hiba: ', 'szamlaszam');
    }

    /**
     * Sztornó. Számla: action-szamla_agent_st (xmlszamlast, tipus=SS) – a sorszám a szlahu_szamlaszam fejlécben jön (URL-kódolva),
     * hiba a szlahu_error fejlécben. Nyugta: action-szamla_agent_nyugta_storno, XML-válasszal.
     *
     * @param array<string, mixed> $business
     *
     * @return array{document_id: null, number: string}
     */
    public function cancel(array $business, string $kind, string $number): array
    {
        $key = (string) $business['szamlazzhu_agent_key'];
        if ($kind === 'receipt') {
            $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
                . '<xmlnyugtast xmlns="http://www.szamlazz.hu/xmlnyugtast"><beallitasok><szamlaagentkulcs>' . self::esc($key) . '</szamlaagentkulcs><pdfLetoltes>false</pdfLetoltes></beallitasok>'
                . '<fejlec><nyugtaszam>' . self::esc($number) . '</nyugtaszam></fejlec></xmlnyugtast>';
            $parsed = $this->postXml('action-szamla_agent_nyugta_storno', $xml, 'nyugtast.xml');
            $receiptNumber = self::findText($parsed, 'nyugtaszam');
            if (strtolower(self::findText($parsed, 'sikeres')) !== 'true' || $receiptNumber === '') {
                $error = self::findText($parsed, 'hibauzenet');
                throw new InvoiceProviderException('Számlázz.hu nyugta-sztornó hiba: ' . ($error === '' ? 'ismeretlen hiba' : $error));
            }

            return ['document_id' => null, 'number' => $receiptNumber];
        }
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<xmlszamlast xmlns="http://www.szamlazz.hu/xmlszamlast"><beallitasok><szamlaagentkulcs>' . self::esc($key) . '</szamlaagentkulcs><eszamla>true</eszamla><szamlaLetoltes>false</szamlaLetoltes></beallitasok>'
            . '<fejlec><szamlaszam>' . self::esc($number) . '</szamlaszam><keltDatum>' . $this->today() . '</keltDatum><tipus>SS</tipus></fejlec>'
            . '<vevo><sendEmail>' . (!empty($business['billingo_auto_send']) ? 'true' : 'false') . '</sendEmail></vevo></xmlszamlast>';
        $response = $this->post('action-szamla_agent_st', $xml, 'storno.xml', 30);
        $status = $response->getStatusCode();
        $text = $response->getContent(false);
        $error = self::header($response, 'szlahu_error');
        $numberHeader = self::header($response, 'szlahu_szamlaszam');
        // valaszVerzio=2-es XML-válasz esetére is felkészülünk.
        if ($numberHeader === '') {
            $body = self::tryParse($text);
            if ($body !== null) {
                $numberHeader = self::findText($body, 'szamlaszam');
                $error = $error !== '' ? $error : self::findText($body, 'hibauzenet');
            }
        }
        if ($status < 200 || $status >= 300 || $error !== '' || $numberHeader === '') {
            throw new InvoiceProviderException('Számlázz.hu sztornó hiba: ' . ($error !== '' ? $error : 'HTTP ' . $status));
        }

        return ['document_id' => null, 'number' => $numberHeader];
    }

    /**
     * A bizonylat PDF-je (a Számlázz.hu-nál nincs nyilvános link, maga a fájl jön).
     *
     * @param array<string, mixed> $business
     */
    public function pdf(array $business, string $kind, string $number): string
    {
        $key = (string) $business['szamlazzhu_agent_key'];
        if ($kind === 'receipt') {
            $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
                . '<xmlnyugtaget xmlns="http://www.szamlazz.hu/xmlnyugtaget"><beallitasok><szamlaagentkulcs>' . self::esc($key) . '</szamlaagentkulcs><pdfLetoltes>true</pdfLetoltes></beallitasok>'
                . '<fejlec><nyugtaszam>' . self::esc($number) . '</nyugtaszam></fejlec></xmlnyugtaget>';
            $parsed = $this->postXml('action-szamla_agent_nyugta_get', $xml, 'nyugtaget.xml');
            $pdf = base64_decode(self::findText($parsed, 'nyugtaPdf'), false);
            if ($pdf === false || $pdf === '') {
                $error = self::findText($parsed, 'hibauzenet');
                throw new InvoiceProviderException('Nem sikerült letölteni a nyugta PDF-et' . ($error === '' ? '.' : ': ' . $error));
            }

            return $pdf;
        }
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<xmlszamlapdf xmlns="http://www.szamlazz.hu/xmlszamlapdf"><szamlaagentkulcs>' . self::esc($key) . '</szamlaagentkulcs><szamlaszam>' . self::esc($number) . '</szamlaszam><valaszVerzio>1</valaszVerzio></xmlszamlapdf>';
        $response = $this->post('action-szamla_agent_pdf', $xml, 'pdf.xml', 30);
        $content = $response->getContent(false);
        if ($response->getStatusCode() >= 300 || !str_starts_with($content, '%PDF')) {
            $error = self::header($response, 'szlahu_error');
            throw new InvoiceProviderException('Nem sikerült letölteni a számla PDF-et' . ($error === '' ? '.' : ': ' . $error));
        }

        return $content;
    }

    /** Belső fizetési mód → Számlázz.hu "fizmod" szöveg. */
    public static function paymentMethodLabel(string $method): string
    {
        return match ($method) {
            'cash' => 'Készpénz', 'transfer' => 'Átutalás', 'other' => 'Egyéb', 'voucher' => 'Utalvány',
            default => 'Bankkártya', // online és helyszíni kártya
        };
    }

    /** Billingo-stílusú beállításból ('27%', 'AAM'…) Számlázz.hu áfakulcs. */
    public static function mapVat(string $vat): string
    {
        return match ($vat) {
            '27%' => '27', '18%' => '18', '5%' => '5', '0%' => '0', 'TAM' => 'TAM',
            default => 'AAM',
        };
    }

    /**
     * Bruttó → [nettó, ÁFA]: a nettót kerekítjük, az ÁFA a különbözet – így a bruttó stimmel.
     *
     * @return array{0: int, 1: int}
     */
    public static function grossToNet(int $gross, string $vatCode): array
    {
        $rate = match ($vatCode) {
            '27' => 0.27, '18' => 0.18, '5' => 0.05,
            default => 0.0,
        };
        if ($rate === 0.0) {
            return [$gross, 0];
        }
        $net = (int) round($gross / (1 + $rate));

        return [$net, $gross - $net];
    }

    /** @param list<array<string, mixed>> $lines */
    private static function itemsXml(array $lines, string $vatDefault): string
    {
        $xml = '';
        foreach ($lines as $line) {
            $gross = (int) round((float) $line['quantity'] * (int) $line['gross_unit_price_huf']);
            $vat = ($line['vat'] ?? '') !== '' ? self::mapVat((string) $line['vat']) : $vatDefault;
            [$net, $tax] = self::grossToNet($gross, $vat);
            $qty = rtrim(rtrim(number_format((float) $line['quantity'], 2, '.', ''), '0'), '.');
            $xml .= '<tetel><megnevezes>' . self::esc((string) $line['name']) . '</megnevezes><mennyiseg>' . ($qty === '' ? '0' : $qty) . '</mennyiseg>'
                . '<mennyisegiEgyseg>' . self::esc((string) $line['unit']) . '</mennyisegiEgyseg><nettoEgysegar>' . $net . '</nettoEgysegar><afakulcs>' . $vat . '</afakulcs>'
                . '<nettoErtek>' . $net . '</nettoErtek><afaErtek>' . $tax . '</afaErtek><bruttoErtek>' . $gross . '</bruttoErtek></tetel>';
        }

        return $xml;
    }

    /** @return array{document_id: null, number: string} */
    private function sendAndParse(string $field, string $xml, string $filename, string $errorPrefix, string $numberTag): array
    {
        $parsed = $this->postXml($field, $xml, $filename);
        $number = self::findText($parsed, $numberTag);
        if (strtolower(self::findText($parsed, 'sikeres')) !== 'true' || $number === '') {
            $error = trim(self::findText($parsed, 'hibauzenet'));
            $code = self::findText($parsed, 'hibakod');
            throw new InvoiceProviderException($errorPrefix . ($error !== '' ? $error : 'Ismeretlen hiba (kód: ' . ($code === '' ? '?' : $code) . ')'));
        }

        return ['document_id' => null, 'number' => $number];
    }

    private function postXml(string $field, string $xml, string $filename): \DOMDocument
    {
        $response = $this->post($field, $xml, $filename, 30);
        $status = $response->getStatusCode();
        if ($status < 200 || $status >= 300) {
            throw new InvoiceProviderException('Számlázz.hu nem elérhető (HTTP ' . $status . ').');
        }
        $body = $response->getContent(false);
        $parsed = self::tryParse($body);
        if ($parsed === null) {
            $this->logger->warning('Számlázz.hu: nem XML válasz érkezett: {body}', ['body' => substr($body, 0, 500)]);
            throw new InvoiceProviderException('Értelmezhetetlen válasz a Számlázz.hu-tól.');
        }

        return $parsed;
    }

    /** Multipart POST: az XML egyetlen fájl-mezőként megy. */
    private function post(string $field, string $xml, string $filename, int $timeout): ResponseInterface
    {
        $boundary = '----kalenda' . bin2hex(random_bytes(12));
        $body = '--' . $boundary . "\r\nContent-Disposition: form-data; name=\"" . $field . '"; filename="' . $filename . "\"\r\nContent-Type: application/octet-stream\r\n\r\n"
            . $xml . "\r\n--" . $boundary . "--\r\n";
        try {
            return $this->http->request('POST', rtrim($this->base, '/') . '/szamla/', [
                'headers' => ['Content-Type' => 'multipart/form-data; boundary=' . $boundary], 'body' => $body, 'timeout' => $timeout,
            ]);
        } catch (\Throwable $e) {
            throw new InvoiceProviderException('A Számlázz.hu nem érhető el (' . $e->getMessage() . ')', 0, $e);
        }
    }

    /** Egy elem szövege bárhol a válaszban, névtértől függetlenül (az első előfordulás). */
    private static function findText(\DOMDocument $xml, string $name): string
    {
        foreach ($xml->getElementsByTagName('*') as $node) {
            if (($node->localName ?? $node->nodeName) === $name) {
                return trim($node->textContent);
            }
        }

        return '';
    }

    private static function tryParse(string $body): ?\DOMDocument
    {
        if (trim($body) === '' || stripos($body, '<!DOCTYPE') !== false) {
            return null;
        }
        $doc = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $ok = $doc->loadXML($body, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $ok ? $doc : null;
    }

    private static function header(ResponseInterface $response, string $name): string
    {
        $value = $response->getHeaders(false)[strtolower($name)][0] ?? '';

        return $value === '' ? '' : urldecode($value);
    }

    private static function has(string $body, string $needle): bool
    {
        return str_contains(mb_strtolower($body), mb_strtolower($needle));
    }

    private function today(): string
    {
        return $this->clock->now()->format('Y-m-d');
    }

    /** A Számlázz.hu a vevő címmezőit nem fogadja üresen: hiányzó adatnál egy szóköz megy. */
    private static function blankToSpace(?string $value): string
    {
        return $value === null || trim($value) === '' ? ' ' : trim($value);
    }

    private static function esc(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
