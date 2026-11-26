<?php

declare(strict_types=1);

namespace App\Dto\Request;

use Symfony\Component\Validator\Constraints as Assert;

/** A számlázó összekötésének beállítása. Üresen hagyott kulcs = a MEGLÉVŐ kulcs marad (a kliens sosem kapja vissza). */
final class InvoicingSettingsRequest
{
    public function __construct(
        #[Assert\NotNull]
        public ?bool $enabled = null,
        #[Assert\NotNull]
        #[Assert\Choice(choices: ['billingo', 'szamlazzhu'])]
        public ?string $provider = null,
        #[Assert\NotNull]
        #[Assert\Choice(choices: ['invoice', 'receipt'])]
        public ?string $documentType = null,
        #[Assert\Choice(choices: ['auto', 'manual'])]
        public ?string $invoiceMode = null,
        #[Assert\Length(max: 500)]
        public ?string $apiKey = null,
        #[Assert\Length(max: 500)]
        public ?string $agentKey = null,
        public ?int $blockId = null,
        public ?int $receiptBlockId = null,
        #[Assert\NotNull]
        public ?string $vat = null,
        #[Assert\NotNull]
        public ?bool $autoSend = null,
        #[Assert\Choice(choices: ['on_sale', 'on_redemption'])]
        public ?string $voucherVatMode = null,
    ) {
    }
}
