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
    public const int LINE_COUNT = 34;

    /**
     * Fields of the "ultimate creditor" block, unused but positionally required.
     */
    private const int ULTIMATE_CREDITOR_LINES = 7;

    /**
     * Blank lines closing the payload after the "EPD" trailer.
     */
    private const int TRAILING_LINES = 3;

    public static function build(
        EsrMode $mode,
        string $iban,
        EsrParty $recipient,
        EsrParty $sender,
        ?int $amount,
        ?string $reference,
        ?string $subject,
    ): string {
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
            self::hasReference($reference) ? 'QRR' : 'NON',
            // "The element must not be filled in for the reference type NON"
            // (Implementation Guidelines 2.3, 4.2.2, element Ref)
            self::hasReference($reference) ? (string) $reference : '',
            $subject ?? '',
            'EPD',                                                  // End payment data
            ...array_fill(0, self::TRAILING_LINES, ''),
        ];

        return implode("\n", $lines);
    }

    /**
     * The amount in francs, or an empty line for an open bill.
     */
    private static function amount(?int $amount): string
    {
        return $amount ? sprintf('%0.2f', $amount / 100) : '';
    }

    /**
     * Whether the bill carries a structured reference.
     *
     * The standard permits three types: "QRR" with a QR-IBAN, and "SCOR" (ISO 11649
     * Creditor Reference) or "NON" with a plain IBAN. This bundle implements QRR and NON;
     * SCOR is not supported.
     */
    private static function hasReference(?string $reference): bool
    {
        return !in_array($reference, [null, '', '0'], true);
    }
}
