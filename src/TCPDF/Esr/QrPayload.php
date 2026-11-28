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

use InvalidArgumentException;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Enum\EsrMode;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Enum\ReferenceType;

/**
 * The Swiss Payments Code (SPC) payload encoded into the QR code.
 *
 * A fixed sequence of 34 lines. Everything the standard does not use is still written as
 * an empty line - the positions carry the meaning, so none of them may be omitted.
 *
 * The two address types differ only in what goes into the four address lines of each
 * party, which {@see EsrParty::payloadLines()} resolves. The payload is plain text and is
 * never HTML-escaped.
 */
abstract class QrPayload
{
    /**
     * Number of lines in a complete payload - a cheap guard against a field going missing.
     */
    public const LINE_COUNT = 34;

    /**
     * The largest amount a QR-bill carries, in centimes: 999 999 999.99 CHF
     * (Implementation Guidelines 2.3, 4.2.2, element `Amt`).
     */
    public const MAX_AMOUNT = 99_999_999_999;

    /**
     * Fields of the "ultimate creditor" block, unused but positionally required.
     */
    private const ULTIMATE_CREDITOR_LINES = 7;

    /**
     * Blank lines closing the payload after the "EPD" trailer.
     */
    private const TRAILING_LINES = 3;

    public static function build(
        EsrMode $mode,
        string $iban,
        EsrParty $recipient,
        EsrParty $sender,
        ?int $amount,
        ?string $reference,
        ?string $subject,
    ): string {
        self::assertAmount($amount);

        $referenceType = ReferenceType::detect($reference);

        $lines = [
            'SPC',                                                  // QRType
            '0200',                                                 // Version
            '1',                                                    // Coding type (UTF-8)
            $iban,                                                  // IBAN / QR-IBAN
            $mode->value,                                           // Creditor address type
            ...$recipient->payloadLines($mode),
            ...array_fill(0, self::ULTIMATE_CREDITOR_LINES, ''),
            self::amount($amount),
            'CHF',
            $mode->value,                                           // Debtor address type
            ...$sender->payloadLines($mode),
            $referenceType->value,
            // "The element must not be filled in for the reference type NON"
            // (Implementation Guidelines 2.3, 4.2.2, element Ref)
            $referenceType->hasReference() ? ReferenceType::normalize($reference) : '',
            $subject ?? '',
            'EPD',                                                  // End payment data
            ...array_fill(0, self::TRAILING_LINES, ''),
        ];

        return implode("\n", $lines);
    }

    /**
     * Reject an amount the QR-bill cannot carry.
     *
     * Implementation Guidelines 2.3, 4.2.2, element `Amt`: 0.01 to 999 999 999.99, or no
     * amount at all. A negative one used to be encoded as such ("-1.00") while the payment
     * part showed an empty amount field, a too large one as it was. Zero keeps its meaning
     * of "no amount".
     *
     * Every entry point calls this before it draws anything or starts a page.
     *
     * @internal
     *
     * @param int|null $amount in centimes
     *
     * @throws InvalidArgumentException if the amount is negative or above {@see MAX_AMOUNT}
     */
    public static function assertAmount(?int $amount): void
    {
        if (null !== $amount && $amount < 0) {
            throw new InvalidArgumentException(sprintf('The QR-bill amount must not be negative, got %d centimes.', $amount));
        }

        if (null !== $amount && $amount > self::MAX_AMOUNT) {
            throw new InvalidArgumentException(sprintf('The QR-bill amount must not exceed %s, got %d centimes.', self::amount(self::MAX_AMOUNT), $amount));
        }
    }

    /**
     * The amount in francs, or an empty line for an open bill.
     */
    private static function amount(?int $amount): string
    {
        return $amount ? sprintf('%0.2f', $amount / 100) : '';
    }
}
