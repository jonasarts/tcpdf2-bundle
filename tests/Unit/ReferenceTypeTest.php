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

use jonasarts\Bundle\TCPDFBundle\TCPDF\Dto\Address;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Enum\EsrMode;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Enum\ReferenceType;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Esr\EsrBill;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Esr\EsrInfoBlocks;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Esr\EsrParty;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Esr\QrPayload;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The three reference types of the QR-bill and how each one is encoded and printed.
 *
 * Implementation Guidelines 2.3, chapters 2.12.2 and 4.2.2.
 */
final class ReferenceTypeTest extends TestCase
{
    private const string QR_IBAN = 'CH4431999123000889012';

    private const string IBAN = 'CH5800791123000889012';

    /**
     * A Creditor Reference always starts with "RF" (2.12.2); a QR reference is 27 digits
     * and can therefore never be confused with one.
     */
    #[DataProvider('detectionProvider')]
    public function testTypeIsDerivedFromTheReference(?string $reference, ReferenceType $expected): void
    {
        $this->assertSame($expected, ReferenceType::detect($reference));
    }

    /**
     * @return iterable<string, array{0: string|null, 1: ReferenceType}>
     */
    public static function detectionProvider(): iterable
    {
        yield 'QR reference' => ['210000000003139471430009017', ReferenceType::QRR];
        yield 'creditor reference' => ['RF18539007547034', ReferenceType::SCOR];
        yield 'creditor reference, lower case' => ['rf18539007547034', ReferenceType::SCOR];
        yield 'creditor reference, padded' => ['  RF18539007547034  ', ReferenceType::SCOR];
        yield 'none' => ['', ReferenceType::NON];
        yield 'null' => [null, ReferenceType::NON];
        yield 'the "0" artefact' => ['0', ReferenceType::NON];
    }

    /**
     * 2.12.2: "Use of the Creditor Reference (ISO 11649) presupposes that an IBAN has been
     * used. A QR-IBAN cannot be used." Only the QR reference selects the QR-IBAN.
     */
    #[DataProvider('accountProvider')]
    public function testAccountFollowsTheReferenceType(?string $reference, string $expectedAccount): void
    {
        $this->assertSame($expectedAccount, $this->bill($reference)->iban);
    }

    /**
     * @return iterable<string, array{0: string|null, 1: string}>
     */
    public static function accountProvider(): iterable
    {
        yield 'QR reference uses the QR-IBAN' => ['210000000003139471430009017', self::QR_IBAN];
        yield 'creditor reference uses the IBAN' => ['RF18539007547034', self::IBAN];
        yield 'no reference uses the IBAN' => ['', self::IBAN];
    }

    /**
     * Chapter 3.5.4: the QR reference is printed in blocks of five read from the right -
     * 27 digits become two characters plus five groups of five - while the Creditor
     * Reference is printed in blocks of four read from the left.
     */
    public function testQrReferenceIsPrintedInBlocksOfFive(): void
    {
        $this->assertSame(
            '21 00000 00003 13947 14300 09017',
            $this->bill('210000000003139471430009017')->referenceFormatted,
        );
    }

    public function testCreditorReferenceIsPrintedInBlocksOfFour(): void
    {
        $this->assertSame('RF18 5390 0754 7034', $this->bill('RF18539007547034')->referenceFormatted);
    }

    public function testNoReferenceIsPrintedAtAll(): void
    {
        $bill = $this->bill('');

        $this->assertSame('', $bill->referenceFormatted);
        $this->assertFalse($bill->hasReference());
        $this->assertSame(
            ['Konto / Zahlbar an', 'Zahlbar durch'],
            array_map(static fn ($block) => $block->heading, EsrInfoBlocks::payment($bill)),
        );
    }

    public function testCreditorReferenceIsPrintedUnderItsHeading(): void
    {
        $blocks = EsrInfoBlocks::payment($this->bill('RF18539007547034'));
        $reference = array_values(array_filter($blocks, static fn ($block) => 'Referenz' === $block->heading));

        $this->assertCount(1, $reference);
        $this->assertSame(['RF18 5390 0754 7034'], $reference[0]->lines);
    }

    /**
     * The payload carries the code and the reference as given, ungrouped.
     */
    #[DataProvider('payloadProvider')]
    public function testPayloadCarriesTheTypeAndTheRawReference(?string $reference, string $expectedType, string $expectedLine): void
    {
        $payload = QrPayload::build(
            EsrMode::MODE_S,
            self::IBAN,
            new EsrParty(name: 'R', street: 'S', buildingNumber: '1', postalCode: '2501', city: 'Biel', countryCode: 'CH'),
            new EsrParty(name: 'Sender', countryCode: 'CH'),
            100,
            $reference,
            '',
        );

        $lines = explode("\n", $payload);

        $this->assertSame($expectedType, $lines[27]);
        $this->assertSame($expectedLine, $lines[28]);
        $this->assertCount(QrPayload::LINE_COUNT, $lines);
    }

    /**
     * @return iterable<string, array{0: string|null, 1: string, 2: string}>
     */
    public static function payloadProvider(): iterable
    {
        yield 'QR reference' => ['210000000003139471430009017', 'QRR', '210000000003139471430009017'];
        yield 'creditor reference' => ['RF18539007547034', 'SCOR', 'RF18539007547034'];
        yield 'none' => ['', 'NON', ''];
        yield 'the "0" artefact' => ['0', 'NON', ''];
    }

    private function bill(?string $reference): EsrBill
    {
        return EsrBill::create(
            EsrMode::MODE_S,
            EsrParty::fromAddress(Address::structured('Robert Schneider AG', 'Rue du Lac', '1268', '2501', 'Biel', 'CH')),
            EsrParty::fromAddress(Address::structured('Pia Rutschmann', 'Grosse Marktgasse', '28', '9400', 'Rorschach', 'CH')),
            self::QR_IBAN,
            self::IBAN,
            199700,
            $reference,
            null,
        );
    }
}
