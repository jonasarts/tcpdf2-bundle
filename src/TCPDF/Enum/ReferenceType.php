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

namespace jonasarts\Bundle\TCPDFBundle\TCPDF\Enum;

use jonasarts\SwissQrBill\ReferenceType as QrReferenceType;

/**
 * The reference types a QR-bill may carry: `QRR`, `SCOR` and `NON`, with the same cases
 * and values as the enum of `jonasarts/swiss-qr-bill` that every method delegates to.
 *
 * @deprecated since 8.6, use jonasarts\SwissQrBill\ReferenceType; removed in 9.0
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
     * @see QrReferenceType::normalize()
     */
    public static function normalize(?string $reference): string
    {
        return QrReferenceType::normalize($reference);
    }

    /**
     * Determine the type of a reference as given.
     *
     * @see QrReferenceType::detect()
     */
    public static function detect(?string $reference): self
    {
        return self::from(QrReferenceType::detect($reference)->value);
    }

    /**
     * Whether a reference is carried at all.
     *
     * @see QrReferenceType::hasReference()
     */
    public function hasReference(): bool
    {
        return $this->toQrBill()->hasReference();
    }

    /**
     * Whether the bill is settled through the QR-IBAN rather than the plain IBAN.
     *
     * @see QrReferenceType::usesQrIban()
     */
    public function usesQrIban(): bool
    {
        return $this->toQrBill()->usesQrIban();
    }

    /**
     * Group size used when the reference is printed.
     *
     * @see QrReferenceType::printBlockSize()
     *
     * @return positive-int
     */
    public function printBlockSize(): int
    {
        return $this->toQrBill()->printBlockSize();
    }

    /**
     * Whether the print grouping is built up from the right-hand end.
     *
     * @see QrReferenceType::printAlignsFromRight()
     */
    public function printAlignsFromRight(): bool
    {
        return $this->toQrBill()->printAlignsFromRight();
    }

    private function toQrBill(): QrReferenceType
    {
        return QrReferenceType::from($this->value);
    }
}
