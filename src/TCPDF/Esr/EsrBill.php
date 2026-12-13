<?php

declare(strict_types=1);

/*
 * This file is part of the jonasarts/tcpdf2-bundle package.
 *
 * (c) Jonas Hauser <symfony@jonasarts.com>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace jonasarts\Bundle\TCPDFBundle\TCPDF\Esr;

use jonasarts\Bundle\TCPDFBundle\TCPDF\Enum\EsrMode;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Enum\ReferenceType;
use jonasarts\SwissQrBill\AddressType;
use jonasarts\SwissQrBill\Exception\InvalidArgumentException as SwissQrBillInvalidArgument;
use jonasarts\SwissQrBill\Mode;
use jonasarts\SwissQrBill\QrBill;

/**
 * A QR-bill with every value already brought into the form the payload and the printed
 * blocks need.
 *
 * A thin wrapper around {@see QrBill} of `jonasarts/swiss-qr-bill` in its lenient mode,
 * the behaviour of this bundle up to 8.5: the bill is built there, and its values are
 * exposed here under the names and types of 8.5.
 *
 * @deprecated since 8.6, use jonasarts\SwissQrBill\QrBill; removed in 9.0
 */
final readonly class EsrBill
{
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
        private QrBill $qrBill,
    ) {
    }

    /**
     * @see QrBill::create() - in the lenient mode, which is deprecated there
     *
     * @throws SwissQrBillInvalidArgument if the amount is negative or above {@see QrPayload::MAX_AMOUNT}
     */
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
        $bill = QrBill::create(
            AddressType::from($mode->value),
            $recipient->toParty(),
            $sender->toParty(),
            $qrIban,
            $iban,
            $amount,
            $reference,
            $subject,
            Mode::LENIENT,
        );

        return new self(
            $mode,
            $recipient,
            $sender,
            $bill->iban,
            $bill->ibanFormatted,
            $bill->reference,
            $bill->referenceFormatted,
            ReferenceType::from($bill->referenceType->value),
            $bill->subject,
            $bill->amount,
            $bill->amountPrinted,
            $bill,
        );
    }

    /**
     * Whether a reference is printed and encoded.
     */
    public function hasReference(): bool
    {
        return $this->qrBill->hasReference();
    }

    /**
     * Whether additional information is printed.
     */
    public function hasSubject(): bool
    {
        return $this->qrBill->hasSubject();
    }

    /**
     * Whether an amount is printed.
     */
    public function hasAmount(): bool
    {
        return $this->qrBill->hasAmount();
    }

    /**
     * The SPC payload encoded into the QR code.
     */
    public function qrPayload(): string
    {
        return $this->qrBill->qrPayload();
    }

    /**
     * The bill as the value object of `jonasarts/swiss-qr-bill`, which the renderer draws.
     *
     * @internal
     */
    public function toQrBill(): QrBill
    {
        return $this->qrBill;
    }
}
