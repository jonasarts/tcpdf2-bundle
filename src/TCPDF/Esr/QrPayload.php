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
use jonasarts\SwissQrBill\AddressType;
use jonasarts\SwissQrBill\Exception\InvalidArgumentException as SwissQrBillInvalidArgument;
use jonasarts\SwissQrBill\Payload;

/**
 * The Swiss Payments Code (SPC) payload encoded into the QR code.
 *
 * A thin wrapper around {@see Payload} of `jonasarts/swiss-qr-bill`, which builds the same
 * 34 lines byte for byte.
 *
 * @deprecated since 8.6, use jonasarts\SwissQrBill\Payload; removed in 9.0
 */
abstract class QrPayload
{
    /**
     * Number of lines in a complete payload.
     */
    public const LINE_COUNT = Payload::LINE_COUNT;

    /**
     * The largest amount a QR-bill carries, in centimes: 999 999 999.99 CHF
     * (Implementation Guidelines 2.3, 4.2.2, element `Amt`).
     */
    public const MAX_AMOUNT = Payload::MAX_AMOUNT;

    /**
     * @see Payload::build()
     *
     * @throws SwissQrBillInvalidArgument if the amount is negative or above {@see MAX_AMOUNT}
     */
    public static function build(
        EsrMode $mode,
        string $iban,
        EsrParty $recipient,
        EsrParty $sender,
        ?int $amount,
        ?string $reference,
        ?string $subject,
    ): string {
        return Payload::build(
            AddressType::from($mode->value),
            $iban,
            $recipient->toParty(),
            $sender->toParty(),
            $amount,
            $reference,
            $subject,
        );
    }

    /**
     * Reject an amount the QR-bill cannot carry.
     *
     * @internal
     *
     * @see Payload::assertAmount()
     *
     * @param int|null $amount in centimes
     *
     * @throws SwissQrBillInvalidArgument if the amount is negative or above {@see MAX_AMOUNT}
     */
    public static function assertAmount(?int $amount): void
    {
        Payload::assertAmount($amount);
    }
}
