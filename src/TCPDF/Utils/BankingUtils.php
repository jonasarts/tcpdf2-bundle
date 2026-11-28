<?php

declare(strict_types=1);

namespace jonasarts\Bundle\TCPDFBundle\TCPDF\Utils;

use InvalidArgumentException;

/**
 * BankingUtils.
 */
abstract class BankingUtils
{
    /**
     * Creates Modulo10 recursive check digit.
     *
     * as found on http://www.developers-guide.net/forums/5431,modulo10-rekursiv
     *
     * @throws InvalidArgumentException if $number contains anything but the digits 0-9
     */
    public static function modulo10(string $number): int
    {
        if (!self::isDigits($number)) {
            throw new InvalidArgumentException('The modulo 10 check digit is only defined for digits');
        }

        $table = [0, 9, 4, 6, 8, 2, 7, 1, 3, 5];
        $next = 0;

        for ($i = 0; $i < strlen($number); ++$i) {
            $next = $table[($next + (int) substr($number, $i, 1)) % 10];
        }

        return (10 - $next) % 10;
    }

    /**
     * Displays a string in blocks of a certain size.
     *
     * Default: right aligned 5char blocks
     * For IBAN: breakStringIntoBlocks($iban, 4, false) = left aligned 4char blocks
     *
     * @param positive-int $blockSize
     */
    public static function breakStringIntoBlocks(string $string, int $blockSize = 5, bool $alignFromRight = true): string
    {
        // if requested, lets reverse the string
        if ($alignFromRight) {
            $string = strrev($string);
        }

        // chop it into blocks
        $string = trim(chunk_split($string, $blockSize, ' '));

        // re-reverse, if needed
        if ($alignFromRight) {
            $string = strrev($string);
        }

        return $string;
    }

    /**
     * Returns 27 characters
     * - no longer returns 32 characters !!!
     *
     * @param string|null $bankingCustomerIdentification 6 digits (exact)
     * @param string      $referenceNumber               20 digits (max))
     *
     * @throws InvalidArgumentException if an input contains anything but the digits 0-9,
     *                                  or has the wrong length
     */
    public static function generateESRReferenceNumber(?string $bankingCustomerIdentification, string $referenceNumber): string
    {
        // a QR reference is digits only (Implementation Guidelines 2.3, 4.2.2, element Ref)
        if (null !== $bankingCustomerIdentification && !self::isDigits($bankingCustomerIdentification)) {
            throw new InvalidArgumentException('banking customer identification must contain digits only');
        }

        if (!self::isDigits($referenceNumber)) {
            throw new InvalidArgumentException('reference number must contain digits only');
        }

        if (null !== $bankingCustomerIdentification) {
            if (strlen($bankingCustomerIdentification) > 6) {
                throw new InvalidArgumentException('banking customer identification has wrong size; > 6');
            }

            if (strlen($bankingCustomerIdentification) < 6) {
                throw new InvalidArgumentException('banking customer identification has wrong size; < 6');
            }

            if (strlen($referenceNumber) > (26 - strlen($bankingCustomerIdentification))) {
                throw new InvalidArgumentException('reference number has wrong size; > 26 - 6');
            }
        } elseif (strlen($referenceNumber) > 26) {
            throw new InvalidArgumentException('reference number has wrong size; > 26');
        }

        if (null !== $bankingCustomerIdentification) {
            // get reference number and fill with zeros
            $completeReferenceNumber = str_pad($referenceNumber, 26 - strlen($bankingCustomerIdentification), '0', \STR_PAD_LEFT);

            // prepend customer identification code
            // 26 =                    6                                26-6=20
            $completeReferenceNumber = $bankingCustomerIdentification.$completeReferenceNumber;
        } else {
            $completeReferenceNumber = str_pad($referenceNumber, 26, '0', \STR_PAD_LEFT);
        }

        // add check digit          +1
        $completeReferenceNumber .= static::modulo10($completeReferenceNumber);

        //     27
        return $completeReferenceNumber;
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
