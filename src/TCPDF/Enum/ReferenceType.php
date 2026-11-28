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

namespace jonasarts\Bundle\TCPDFBundle\TCPDF\Enum;

/**
 * The reference types a QR-bill may carry.
 *
 * Implementation Guidelines 2.3, chapter 4.2.2, element `Tp`: "Must contain the code QRR
 * where a QR-IBAN is used; where the IBAN is used, either the SCOR or NON code can be
 * entered."
 *
 * The type follows from the reference itself, so callers do not select it: a Creditor
 * Reference always starts with "RF" (2.12.2), and a QR reference is 27 digits and can
 * therefore never be mistaken for one.
 */
enum ReferenceType: string
{
    /** QR reference - 27 digits, settled through a QR-IBAN. */
    case QRR = 'QRR';

    /** Creditor Reference per ISO 11649 - "RF" plus check digits, settled through an IBAN. */
    case SCOR = 'SCOR';

    /** No reference. */
    case NON = 'NON';

    /**
     * The reference as it is encoded: without any whitespace.
     *
     * Neither reference type allows whitespace (4.2.2, element `Ref`), but a reference is
     * often copied from a printed bill, where it is grouped. Dropping it everywhere, not
     * just at the ends, keeps such a copy from reaching the QR code or being mis-detected.
     */
    public static function normalize(?string $reference): string
    {
        return preg_replace('/\s+/u', '', $reference ?? '') ?? '';
    }

    /**
     * Determine the type of a reference as given.
     */
    public static function detect(?string $reference): self
    {
        $reference = self::normalize($reference);

        if ('' === $reference || '0' === $reference) {
            return self::NON;
        }

        return str_starts_with(strtoupper($reference), 'RF') ? self::SCOR : self::QRR;
    }

    /**
     * Whether a reference is carried at all. `NON` leaves the reference element empty and
     * prints no reference block.
     */
    public function hasReference(): bool
    {
        return self::NON !== $this;
    }

    /**
     * Whether the bill is settled through the QR-IBAN rather than the plain IBAN.
     *
     * Only the QR reference uses it; a Creditor Reference explicitly must not
     * (2.12.2: "Use of the Creditor Reference (ISO 11649) presupposes that an IBAN has
     * been used. A QR-IBAN cannot be used.").
     */
    public function usesQrIban(): bool
    {
        return self::QRR === $this;
    }

    /**
     * Group size used when the reference is printed.
     *
     * Chapter 3.5.4: the QR reference is printed in blocks of five, read from the right so
     * the 27 digits come out as two characters plus five groups of five; the Creditor
     * Reference is printed in blocks of four, read from the left.
     *
     * @return positive-int
     */
    public function printBlockSize(): int
    {
        return self::SCOR === $this ? 4 : 5;
    }

    /**
     * Whether the print grouping is built up from the right-hand end.
     */
    public function printAlignsFromRight(): bool
    {
        return self::QRR === $this;
    }
}
