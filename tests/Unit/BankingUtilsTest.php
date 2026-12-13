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

namespace jonasarts\Bundle\TCPDFBundle\Tests\Unit;

use jonasarts\Bundle\TCPDFBundle\Exception\InvalidArgumentException;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Utils\BankingUtils;
use jonasarts\SwissQrBill\Exception\InvalidArgumentException as SwissQrBillInvalidArgument;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Fixed test vectors for the Swiss ESR banking helpers.
 *
 * Expected values were computed independently from the recursive modulo-10
 * algorithm and the documented padding rules, then locked here as regression.
 */
class BankingUtilsTest extends TestCase
{
    /**
     * @return iterable<string, array{string, int}>
     */
    public static function modulo10Provider(): iterable
    {
        yield 'zero' => ['0', 0];
        yield 'one' => ['1', 1];
        yield 'digits 1..9' => ['123456789', 4];
        yield 'esr reference 26' => ['210000000003139471430009017', 0];
        yield 'odd length' => ['313947143000901', 8];
    }

    #[DataProvider('modulo10Provider')]
    public function testModulo10(string $number, int $expected): void
    {
        $this->assertSame($expected, BankingUtils::modulo10($number));
    }

    public function testBreakStringIntoBlocksReferenceRightAligned(): void
    {
        // default: 5-char blocks, aligned from the right
        $this->assertSame(
            '21 00000 00003 13947 14300 09017',
            BankingUtils::breakStringIntoBlocks('210000000003139471430009017'),
        );
    }

    public function testBreakStringIntoBlocksIbanLeftAligned(): void
    {
        // IBAN: 4-char blocks, aligned from the left
        $this->assertSame(
            'CH44 3199 9123 0008 8901 2',
            BankingUtils::breakStringIntoBlocks('CH4431999123000889012', 4, false),
        );
    }

    public function testGenerateEsrReferenceWithoutCustomerIdentification(): void
    {
        $result = BankingUtils::generateESRReferenceNumber(null, '3139471430009017');

        $this->assertSame('000000000031394714300090175', $result);
        $this->assertSame(27, strlen($result));
    }

    public function testGenerateEsrReferenceWithCustomerIdentification(): void
    {
        $result = BankingUtils::generateESRReferenceNumber('123456', '12345');

        $this->assertSame('123456000000000000000123456', $result);
        $this->assertSame(27, strlen($result));
    }

    public function testGenerateEsrReferenceEmptyReference(): void
    {
        $result = BankingUtils::generateESRReferenceNumber(null, '');

        $this->assertSame('000000000000000000000000000', $result);
        $this->assertSame(27, strlen($result));
    }

    public function testGenerateEsrReferenceRejectsTooLongCustomerIdentification(): void
    {
        $this->expectException(InvalidArgumentException::class);

        BankingUtils::generateESRReferenceNumber('1234567', '12345');
    }

    public function testGenerateEsrReferenceRejectsTooShortCustomerIdentification(): void
    {
        $this->expectException(InvalidArgumentException::class);

        BankingUtils::generateESRReferenceNumber('12345', '12345');
    }

    public function testGenerateEsrReferenceRejectsOversizeReferenceWithoutCustomer(): void
    {
        $this->expectException(InvalidArgumentException::class);

        // 27 digits > 26
        BankingUtils::generateESRReferenceNumber(null, '123456789012345678901234567');
    }

    public function testGenerateEsrReferenceRejectsOversizeReferenceWithCustomer(): void
    {
        $this->expectException(InvalidArgumentException::class);

        // 21 digits > (26 - 6)
        BankingUtils::generateESRReferenceNumber('123456', '123456789012345678901');
    }

    /**
     * A QR reference consists of digits only (Implementation Guidelines 2.3, 4.2.2,
     * element Ref), and the modulo 10 check digit is only defined for digits. A non-digit
     * used to be read as 0 - '12a4' got a check digit, and generateESRReferenceNumber(null,
     * 'ABC') returned "00000000000000000000000ABC0".
     *
     * Swept: every non-digit below, at every position of a valid input, for each of the
     * three inputs. The trailing newline matters - "$" in a regular expression also
     * matches before one.
     */
    public function testNonDigitsAreRejectedAtEveryPosition(): void
    {
        $inputs = [
            'reference number' => [static fn (string $value): string => BankingUtils::generateESRReferenceNumber(null, $value), '3139471430009017', 'reference number must contain digits only'],
            'customer identification' => [static fn (string $value): string => BankingUtils::generateESRReferenceNumber($value, '12345'), '12345', 'banking customer identification must contain digits only'],
            'modulo 10 input' => [BankingUtils::modulo10(...), '3139471430009017', 'modulo 10 check digit is only defined for digits'],
        ];

        foreach ($inputs as $name => [$call, $valid, $message]) {
            foreach (['a', 'Z', ' ', '-', '.', '/', '+', "\n", "\t", 'é', "\u{0663}", "\0"] as $char) {
                // the customer identification has to stay six characters long, or the length
                // check would answer first
                $positions = 'customer identification' === $name ? range(0, 5) : range(0, \strlen($valid));

                foreach ($positions as $i) {
                    $value = 'customer identification' === $name
                        ? substr($valid.'0', 0, $i).$char.substr($valid.'0', $i + 1)
                        : substr($valid, 0, $i).$char.substr($valid, $i);

                    try {
                        $call($value);
                        $this->fail(sprintf('%s %s was accepted', $name, json_encode($value)));
                    } catch (InvalidArgumentException|SwissQrBillInvalidArgument $e) {
                        $this->assertStringContainsString($message, $e->getMessage(), $name.' '.json_encode($value));
                    }
                }
            }
        }
    }

    /**
     * Digits stay accepted, the empty reference number included (it is padded with zeros).
     */
    public function testDigitsAreAccepted(): void
    {
        // an empty customer identification is digits-only too - the length check answers
        try {
            BankingUtils::generateESRReferenceNumber('', '12345');
            $this->fail('an empty banking customer identification was accepted');
        } catch (InvalidArgumentException $invalidArgumentException) {
            $this->assertSame('banking customer identification has wrong size; < 6', $invalidArgumentException->getMessage());
        }

        $this->assertSame('000000000000000000000000000', BankingUtils::generateESRReferenceNumber(null, ''));
        $this->assertSame(0, BankingUtils::modulo10(''));

        $reference = BankingUtils::generateESRReferenceNumber('123456', '0123456789');
        $this->assertSame(27, \strlen($reference));
        $this->assertSame((string) BankingUtils::modulo10(substr($reference, 0, 26)), $reference[26]);
    }
}
