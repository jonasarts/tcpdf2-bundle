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

namespace jonasarts\Bundle\TCPDFBundle\TCPDF\Utils;

use jonasarts\Bundle\TCPDFBundle\Exception\InvalidArgumentException;
use jonasarts\SwissQrBill\Checksum;
use jonasarts\SwissQrBill\Exception\InvalidArgumentException as SwissQrBillInvalidArgument;
use jonasarts\SwissQrBill\Format;
use jonasarts\SwissQrBill\QrReference;

/**
 * BankingUtils.
 *
 * Thin wrappers around `jonasarts/swiss-qr-bill`. Only the input rules of 8.5 stay here -
 * the "exactly six digits" banking customer identification, the lengths and the
 * messages - because the library's {@see QrReference::generate()} has none of them.
 *
 * @deprecated since 8.6, use jonasarts\SwissQrBill\QrReference and jonasarts\SwissQrBill\Format; removed in 9.0
 */
abstract class BankingUtils
{
    /**
     * Length of a QR reference without its check digit.
     */
    private const int REFERENCE_PAYLOAD_LENGTH = 26;

    /**
     * Length of the banking customer identification, where one is given.
     */
    private const int CUSTOMER_IDENTIFICATION_LENGTH = 6;

    /**
     * Creates Modulo10 recursive check digit.
     *
     * @deprecated since 8.6, use jonasarts\SwissQrBill\QrReference::generate() or ::isValid(); removed in 9.0
     *
     * @throws SwissQrBillInvalidArgument if $number contains anything but the digits 0-9
     */
    public static function modulo10(string $number): int
    {
        return Checksum::mod10Recursive($number);
    }

    /**
     * Displays a string in blocks of a certain size.
     *
     * Default: right aligned 5char blocks
     * For IBAN: breakStringIntoBlocks($iban, 4, false) = left aligned 4char blocks
     *
     * @deprecated since 8.6, use jonasarts\SwissQrBill\Format::blocks(); removed in 9.0
     *
     * @param positive-int $blockSize
     */
    public static function breakStringIntoBlocks(string $string, int $blockSize = 5, bool $alignFromRight = true): string
    {
        return Format::blocks($string, $blockSize, $alignFromRight);
    }

    /**
     * Returns 27 characters
     * - no longer returns 32 characters !!!
     *
     * The library pads prefix and payload together on the left, so the reference number is
     * padded to its 20 or 26 digits here first, which keeps the customer identification in
     * front as in 8.5. A reference of zeros only - (null, '') among others - is returned as
     * 27 zeros, as in 8.5; the library rejects it (Implementation Guidelines 2.3, 2.12).
     *
     * @deprecated since 8.6, use jonasarts\SwissQrBill\QrReference::generate(); removed in 9.0
     *
     * @param string|null $bankingCustomerIdentification 6 digits (exact)
     * @param string      $referenceNumber               20 digits (max))
     *
     * @throws InvalidArgumentException if an input contains anything but the digits 0-9,
     *                                  or has the wrong length
     */
    public static function generateESRReferenceNumber(?string $bankingCustomerIdentification, string $referenceNumber): string
    {
        if (null !== $bankingCustomerIdentification && !self::isDigits($bankingCustomerIdentification)) {
            throw new InvalidArgumentException('banking customer identification must contain digits only');
        }

        if (!self::isDigits($referenceNumber)) {
            throw new InvalidArgumentException('reference number must contain digits only');
        }

        if (null !== $bankingCustomerIdentification) {
            if (strlen($bankingCustomerIdentification) > self::CUSTOMER_IDENTIFICATION_LENGTH) {
                throw new InvalidArgumentException('banking customer identification has wrong size; > 6');
            }

            if (strlen($bankingCustomerIdentification) < self::CUSTOMER_IDENTIFICATION_LENGTH) {
                throw new InvalidArgumentException('banking customer identification has wrong size; < 6');
            }

            if (strlen($referenceNumber) > self::REFERENCE_PAYLOAD_LENGTH - self::CUSTOMER_IDENTIFICATION_LENGTH) {
                throw new InvalidArgumentException('reference number has wrong size; > 26 - 6');
            }
        } elseif (strlen($referenceNumber) > self::REFERENCE_PAYLOAD_LENGTH) {
            throw new InvalidArgumentException('reference number has wrong size; > 26');
        }

        $prefix = $bankingCustomerIdentification ?? '';
        $payload = str_pad($referenceNumber, self::REFERENCE_PAYLOAD_LENGTH - strlen($prefix), '0', \STR_PAD_LEFT);

        if ('' === trim($prefix.$payload, '0')) {
            // the check digit of zeros only is 0
            return str_repeat('0', self::REFERENCE_PAYLOAD_LENGTH + 1);
        }

        return QrReference::generate($payload, $prefix);
    }

    /**
     * Whether the string consists of ASCII digits only; the empty string does.
     *
     * Not ctype_digit() (false for ''), and the "D" modifier, because "$" alone also matches
     * before a trailing newline.
     */
    private static function isDigits(string $value): bool
    {
        return 1 === preg_match('/^[0-9]*$/D', $value);
    }
}
