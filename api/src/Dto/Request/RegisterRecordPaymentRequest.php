<?php

declare(strict_types=1);

namespace App\Dto\Request;

use Symfony\Component\Validator\Constraints as Assert;

/** Egyéb bevétel, ill. kasszába befizetés / kivét. A bizonylat-kiállítás mezői (issue_document, customer_*, vat) a számlázás fázisában működnek. */
final class RegisterRecordPaymentRequest
{
    public function __construct(
        #[Assert\NotNull]
        #[Assert\Choice(choices: ['income', 'cash_in', 'cash_out'])]
        public ?string $kind = null,
        #[Assert\NotNull]
        #[Assert\Choice(choices: ['cash', 'card', 'transfer', 'other'])]
        public ?string $method = null,
        #[Assert\NotNull]
        #[Assert\Range(min: 1, max: 100000000)]
        public ?int $amountHuf = null,
        #[Assert\Length(max: 255)]
        public ?string $description = null,
        public ?\DateTimeImmutable $date = null,
        public ?bool $issueDocument = null,
        #[Assert\Length(max: 255)]
        public ?string $customerName = null,
        #[Assert\Email]
        #[Assert\Length(max: 255)]
        public ?string $customerEmail = null,
        #[Assert\Length(max: 10)]
        public ?string $vat = null,
    ) {
    }
}
