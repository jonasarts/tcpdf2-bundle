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

use jonasarts\Bundle\TCPDFBundle\TCPDF\Enum\EsrMode;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Esr\EsrBill;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Esr\EsrInfoBlock;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Esr\EsrInfoBlocks;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Esr\EsrParty;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Esr\QrPayload;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * What the bill prints, checked against what it encodes.
 *
 * Implementation Guidelines 2.3, 3.5.3 / 3.6.3: the printed amount uses a blank as the
 * thousands separator and a full stop as the decimal separator, with two decimals
 * ("CHF 1 590.00"). 3.5.4 / 3.6.2: the printed values are the ones in the Swiss QR Code.
 */
final class EsrBillTest extends TestCase
{
    /**
     * The guidelines' own examples.
     */
    public function testTheAmountIsPrintedAsTheGuidelinesShowIt(): void
    {
        $this->assertSame('1 590.00', $this->bill(159000)->amountPrinted);
        $this->assertSame('0.10', $this->bill(10)->amountPrinted);
        $this->assertSame('999 999 999.99', $this->bill(QrPayload::MAX_AMOUNT)->amountPrinted);
    }

    /**
     * Swept over every change in the number of digits, from one centime to the maximum:
     * the printed amount is grouped in threes from the decimal point, and without the
     * blanks it is exactly the amount the QR code carries.
     */
    public function testThePrintedAmountIsTheEncodedOneGroupedInThrees(): void
    {
        $amounts = [];
        for ($power = 1; $power <= 11; ++$power) {
            $amounts[] = 10 ** ($power - 1);
            $amounts[] = 10 ** $power - 1;
        }

        foreach ($amounts as $amount) {
            $bill = $this->bill($amount);
            $encoded = explode("\n", $bill->qrPayload())[18];

            $this->assertMatchesRegularExpression('/^\d{1,3}( \d{3})*\.\d{2}$/', $bill->amountPrinted, (string) $amount);
            $this->assertSame($encoded, str_replace(' ', '', $bill->amountPrinted), (string) $amount);
        }
    }

    /**
     * "0" is a value like any other. It used to be taken for "nothing" when printing - a
     * payer named "0" got the blank "Zahlbar durch (Name/Adresse)" field - while the QR
     * code carried it, so the printed bill did not match its code.
     *
     * @param array<string, string> $payerFields
     */
    #[DataProvider('zeroValueProvider')]
    public function testAZeroIsPrintedAsItIsEncoded(EsrMode $mode, array $payerFields, string $subject, string $expectedLine): void
    {
        $bill = EsrBill::create(
            $mode,
            new EsrParty(name: 'Robert Schneider AG', street: 'Rue du Lac', buildingNumber: '1268', postalCode: '2501', city: 'Biel', countryCode: 'CH'),
            new EsrParty(...['name' => 'Pia Rutschmann', 'countryCode' => 'CH', ...$payerFields]),
            'CH4431999123000889012',
            'CH5800791123000889012',
            199700,
            '210000000003139471430009017',
            $subject,
        );

        $this->assertContains($expectedLine, explode("\n", $bill->qrPayload()));

        foreach ([EsrInfoBlocks::receipt($bill), EsrInfoBlocks::payment($bill)] as $part => $blocks) {
            $headings = array_map(static fn (EsrInfoBlock $block): string => $block->heading, $blocks);
            $lines = array_merge(...array_map(static fn (EsrInfoBlock $block): array => $block->lines, $blocks));

            $this->assertContains('Zahlbar durch', $headings, 'part '.$part);
            $this->assertNotContains('Zahlbar durch (Name/Adresse)', $headings, 'part '.$part);

            // the receipt does not show the additional information
            if ('' !== $subject && 0 === $part) {
                continue;
            }

            $this->assertContains($expectedLine, $lines, 'part '.$part);
        }
    }

    /**
     * @return iterable<string, array{0: EsrMode, 1: array<string, string>, 2: string, 3: string}>
     */
    public static function zeroValueProvider(): iterable
    {
        yield 'payer named "0"' => [EsrMode::MODE_S, ['name' => '0'], '', '0'];
        yield 'additional information "0"' => [EsrMode::MODE_S, [], '0', '0'];
        yield 'address line "0" (mode K)' => [EsrMode::MODE_K, ['addressLine1' => '0'], '', '0'];
    }

    private function bill(int $amount): EsrBill
    {
        $party = new EsrParty(name: 'Robert Schneider AG', street: 'Rue du Lac', buildingNumber: '1268', postalCode: '2501', city: 'Biel', countryCode: 'CH');

        return EsrBill::create(EsrMode::MODE_S, $party, $party, 'CH4431999123000889012', 'CH5800791123000889012', $amount, '210000000003139471430009017', '');
    }
}
