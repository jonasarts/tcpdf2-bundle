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

namespace jonasarts\Bundle\TCPDFBundle\Tests\Unit;

use jonasarts\Bundle\TCPDFBundle\TCPDF\Enum\EsrMode;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Esr\EsrBill;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Esr\EsrHtmlBlocks;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Esr\EsrParty;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Esr\QrPayload;
use jonasarts\Bundle\TCPDFBundle\TCPDF\PDFHelper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Golden-master tests locking the SPC (Swiss QR-bill) payload byte layout,
 * including the empty lines mandated by the standard. If these fail, the QR
 * content changed — review against the QR-bill spec before updating fixtures.
 */
class QrPayloadTest extends TestCase
{
    public function testGetQrDataSMatchesGolden(): void
    {
        $expected = file_get_contents(__DIR__.'/../fixtures/qr_s_example.txt');

        $actual = PDFHelper::getQrDataS(
            'CH5800791123000889012',
            'Robert Schneider AG',
            'Rue du Lac',
            '1268/2/22',
            '2501',
            'Biel',
            'CH',
            null,
            'Pia-Maria Rutschmann-Schnyder',
            'Grosse Marktgasse',
            '28',
            '9400',
            'Rorschach',
            'CH',
            '',
            '',
        );

        $this->assertSame($expected, $actual);
    }

    public function testGetQrDataKMatchesGolden(): void
    {
        $expected = file_get_contents(__DIR__.'/../fixtures/qr_k_example.txt');

        $actual = QrPayload::build(
            EsrMode::MODE_K,
            'CH4431999123000889012',
            new EsrParty(
                name: 'Robert Schneider AG',
                addressLine1: 'Rue du Lac 1268',
                addressLine2: '2501 Biel',
                countryCode: 'CH',
            ),
            new EsrParty(
                name: 'Pia-Maria Rutschmann-Schnyder',
                addressLine1: 'Grosse Marktgasse 28',
                addressLine2: '9400 Rorschach',
                countryCode: 'CH',
            ),
            199700,
            '210000000003139471430009017',
            'Order from 15.06.2026',
        );

        $this->assertSame($expected, $actual);
    }

    public function testReferenceTypeIsQrrWhenReferencePresent(): void
    {
        $payload = PDFHelper::getQrDataS(
            'CH5800791123000889012', 'R', 'S', '1', '2501', 'Biel', 'CH', 100,
            'Sender', 'St', '2', '9400', 'City', 'CH', '210000000003139471430009017', '',
        );

        $this->assertStringContainsString("\nQRR\n", $payload);
    }

    public function testReferenceTypeIsNonWhenReferenceEmpty(): void
    {
        $payload = PDFHelper::getQrDataS(
            'CH5800791123000889012', 'R', 'S', '1', '2501', 'Biel', 'CH', 100,
            'Sender', 'St', '2', '9400', 'City', 'CH', '', '',
        );

        $this->assertStringContainsString("\nNON\n", $payload);
    }

    /**
     * Implementation Guidelines 2.3, chapter 4.2.2, element Ref: "The element must not be
     * filled in for the reference type NON." A value that does not qualify as a reference
     * must therefore not be carried over into the reference line.
     */
    public function testReferenceLineIsEmptyWhenTypeIsNon(): void
    {
        foreach (['', '0', null] as $reference) {
            $payload = QrPayload::build(
                EsrMode::MODE_S,
                'CH5800791123000889012',
                new EsrParty(name: 'R', street: 'S', buildingNumber: '1', postalCode: '2501', city: 'Biel', countryCode: 'CH'),
                new EsrParty(name: 'Sender', countryCode: 'CH'),
                100,
                $reference,
                '',
            );

            $this->assertStringContainsString("\nNON\n\n", $payload, sprintf('reference %s', var_export($reference, true)));
        }
    }

    /**
     * The 34 elements of the Swiss QR Code, chapter 4.2.2 and Annex A: four header
     * elements, 7 per party for creditor, ultimate creditor and ultimate debtor, amount
     * and currency, reference type and reference, the unstructured message, the "EPD"
     * trailer, billing information and the two alternative-procedure elements.
     */
    #[DataProvider('modeProvider')]
    public function testPayloadHasThirtyFourElements(EsrMode $mode): void
    {
        $payload = QrPayload::build(
            $mode,
            'CH5800791123000889012',
            new EsrParty(name: 'R', addressLine1: 'A1', street: 'S', buildingNumber: '1', postalCode: '2501', city: 'Biel', countryCode: 'CH'),
            new EsrParty(name: 'Sender', addressLine1: 'A1', street: 'St', buildingNumber: '2', postalCode: '9400', city: 'City', countryCode: 'CH'),
            100,
            '210000000003139471430009017',
            'Subject',
        );

        $lines = explode("\n", $payload);

        $this->assertCount(QrPayload::LINE_COUNT, $lines);
        $this->assertSame(34, QrPayload::LINE_COUNT);

        // the seven positionally required, always empty "ultimate creditor" elements
        $this->assertSame(array_fill(0, 7, ''), \array_slice($lines, 11, 7));

        // the trailer, followed by billing information and the two alternative procedures
        $this->assertSame('EPD', $lines[30]);
        $this->assertSame(['', '', ''], \array_slice($lines, 31, 3));
    }

    /**
     * @return iterable<string, array{0: EsrMode}>
     */
    public static function modeProvider(): iterable
    {
        yield 'structured' => [EsrMode::MODE_S];
        yield 'combined' => [EsrMode::MODE_K];
    }

    public function testPayloadStartsWithSpcHeader(): void
    {
        $payload = PDFHelper::getQrDataS(
            'CH5800791123000889012', 'R', 'S', '1', '2501', 'Biel', 'CH', null,
            'Sender', 'St', '2', '9400', 'City', 'CH', '', '',
        );

        $this->assertStringStartsWith("SPC\n0200\n1\n", $payload);
        $this->assertSame(34, substr_count($payload, "\n") + 1);
    }

    /**
     * Security regression: dynamic values printed into an HTML cell must be escaped so
     * master data cannot inject markup into the rendered document.
     *
     * Asserted on the rendered block rather than on the escaping helper, so the guarantee
     * is checked where it actually has to hold.
     */
    public function testPrintedBlocksEscapeMasterData(): void
    {
        $bill = EsrBill::create(
            EsrMode::MODE_K,
            new EsrParty(name: '<b>A&B"\'</b>', addressLine1: '<i>Street</i>', countryCode: 'CH'),
            new EsrParty(name: 'Payer <script>', countryCode: 'CH'),
            'CH4431999123000889012',
            'CH5800791123000889012',
            199700,
            '210000000003139471430009017',
            'Subject <img>',
        );

        foreach ([EsrHtmlBlocks::receipt($bill), EsrHtmlBlocks::payment($bill)] as $html) {
            $this->assertStringContainsString('&lt;b&gt;A&amp;B&quot;&#039;&lt;/b&gt;', $html);
            $this->assertStringContainsString('&lt;i&gt;Street&lt;/i&gt;', $html);
            $this->assertStringContainsString('Payer &lt;script&gt;', $html);
            $this->assertStringNotContainsString('<script>', $html);
            $this->assertStringNotContainsString('<b>', $html);
        }

        $this->assertStringContainsString('Subject &lt;img&gt;', EsrHtmlBlocks::payment($bill));
    }

    /**
     * The QR payload is plain text and must NOT be escaped - a bank scanner reads the
     * bytes, not HTML.
     */
    public function testQrPayloadIsNotEscaped(): void
    {
        $payload = QrPayload::build(
            EsrMode::MODE_K,
            'CH4431999123000889012',
            new EsrParty(name: 'A&B', countryCode: 'CH'),
            new EsrParty(name: 'C&D', countryCode: 'CH'),
            null,
            '',
            '',
        );

        $this->assertStringContainsString("\nA&B\n", $payload);
        $this->assertStringNotContainsString('&amp;', $payload);
    }
}
