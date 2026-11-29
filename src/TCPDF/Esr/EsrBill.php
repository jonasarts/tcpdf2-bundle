<?php

declare(strict_types=1);

/*
 * This file is part of the TCPDF bundle package.
 *
 * (c) Jonas Hauser <symfony@jonasarts.com>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace jonasarts\Bundle\TCPDFBundle\TCPDF\Esr;

use jonasarts\Bundle\TCPDFBundle\TCPDF\Enum\EsrMode;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Enum\ReferenceType;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Utils\BankingUtils;

/**
 * A QR-bill with every value already brought into the form the payload and the printed
 * blocks need: account selected, IBAN and reference grouped into blocks, amount
 * formatted, texts trimmed and cut to length.
 *
 * Normalising once, up front, is what keeps the renderer free of the string handling that
 * used to be interleaved with the drawing calls.
 */
final readonly class EsrBill
{
    /**
     * Subject line limit from the QR-bill implementation guidelines.
     */
    private const MAX_SUBJECT = 140;

    private const ELLIPSIS = '...';

    private function __construct(
        public EsrMode $mode,
        public EsrParty $recipient,
        public EsrParty $sender,
        /** The account actually printed and encoded - QR-IBAN or plain IBAN. */
        public string $iban,
        /** The same account in groups of four, as printed. */
        public string $ibanFormatted,
        public string $reference,
        /** The reference grouped as printed; empty without a reference. */
        public string $referenceFormatted,
        public ReferenceType $referenceType,
        public string $subject,
        public ?int $amount,
        /** The amount as printed next to "CHF"; "0.00" for an open bill. */
        public string $amountPrinted,
    ) {
    }

    public static function create(
        EsrMode $mode,
        EsrParty $recipient,
        EsrParty $sender,
        string $qrIban,
        string $iban,
        ?int $amount,
        ?string $reference,
        ?string $subject,
    ): self {
        QrPayload::assertAmount($amount);

        $reference = ReferenceType::normalize($reference);
        $referenceType = ReferenceType::detect($reference);

        // only the QR reference is settled through the QR-IBAN
        $account = $referenceType->usesQrIban() ? $qrIban : $iban;

        return new self(
            $mode,
            $recipient,
            $sender,
            $account,
            implode(' ', str_split($account, 4)),
            $reference,
            // the QR reference no longer carries the banking customer identification (no bic)
            $referenceType->hasReference()
                ? BankingUtils::breakStringIntoBlocks($reference, $referenceType->printBlockSize(), $referenceType->printAlignsFromRight())
                : '',
            $referenceType,
            mb_strimwidth(trim($subject ?? ''), 0, self::MAX_SUBJECT, self::ELLIPSIS, 'UTF-8'),
            $amount,
            self::printedAmount($amount),
        );
    }

    /**
     * Whether a reference is printed and encoded.
     */
    public function hasReference(): bool
    {
        return $this->referenceType->hasReference();
    }

    /**
     * Whether additional information is printed. Only an empty one is left out: "0" is
     * encoded, so it is printed too.
     */
    public function hasSubject(): bool
    {
        return '' !== $this->subject;
    }

    /**
     * Whether an amount is printed. An open bill gets a corner-marked field instead.
     */
    public function hasAmount(): bool
    {
        return $this->amount > 0;
    }

    /**
     * The SPC payload encoded into the QR code.
     */
    public function qrPayload(): string
    {
        return QrPayload::build(
            $this->mode,
            $this->iban,
            $this->recipient,
            $this->sender,
            $this->amount,
            $this->reference,
            $this->subject,
        );
    }

    /**
     * The amount as printed: a blank as the thousands separator, a full stop as the decimal
     * separator, two decimals - "1 590.00" (Implementation Guidelines 2.3, 3.5.3).
     *
     * Computed in whole centimes rather than through a float, so no amount the range allows
     * is rounded. An open bill prints no amount; "0.00" stands in for it.
     */
    private static function printedAmount(?int $amount): string
    {
        if (null === $amount || $amount <= 0) {
            return '0.00';
        }

        return number_format(intdiv($amount, 100), 0, '.', ' ').sprintf('.%02d', $amount % 100);
    }
}
