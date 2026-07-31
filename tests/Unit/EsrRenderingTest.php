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

use jonasarts\Bundle\TCPDFBundle\TCPDF\Dto\Address;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Dto\EsrPayment;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Enum\EsrMode;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Esr\EsrBill;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Esr\EsrHtmlBlocks;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Esr\EsrLayout;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Esr\EsrParty;
use jonasarts\Bundle\TCPDFBundle\TCPDF\TCPDF;
use PHPUnit\Framework\TestCase;

/**
 * Renders complete QR-bills through the real engine.
 *
 * The counterpart to `EsrLayoutTest`: that one records the drawing calls against a test
 * double and asserts the choreography — which call, in which order, with which
 * millimetres. It deliberately stubs `drawQrCode()`, `drawImage()`, `addHTMLCell()` and
 * `measureHtmlHeight()`, so it would stay green even if none of them worked.
 *
 * This test performs the choreography for real: the barcode is generated, the two assets
 * are embedded, the printed blocks are laid out by the HTML renderer and measured. It
 * makes no claim about where anything lands — that is the golden test's job — only that
 * the engine executes it and yields a document.
 */
final class EsrRenderingTest extends TestCase
{
    /**
     * Guards against the bill silently degrading to "a few lines of text".
     *
     * Measured on this engine: an empty A4 page is ~6.4 KB, a page with one line of text
     * ~6.5 KB, a page carrying an open bill ~14.5 KB and one carrying a full bill ~17.6 KB.
     * The QR code's module rectangles and the two embedded images account for the
     * difference.
     */
    private const int MIN_PLAUSIBLE_SIZE = 12000;

    public function testRendersAFullBillIntoARealPdf(): void
    {
        $pdf = TCPDF::createA4();
        $pdf->addPage();

        $pdf->addEsrPaymentFooter($this->payment(199700, '210000000003139471430009017'), $this->recipient(), $this->payer());

        $out = $pdf->getOutPDFString();

        $this->assertStringStartsWith('%PDF-', $out);
        $this->assertGreaterThan(self::MIN_PLAUSIBLE_SIZE, strlen($out));
        $this->assertSame(1, $pdf->getNumPages(), 'the footer variant must not start a new page here');
    }

    /**
     * The open bill exercises what the full one does not: `measureHtmlHeight()` on a real
     * document, and the corner-marked fill-in fields drawn from its result.
     */
    public function testRendersAnOpenBillIntoARealPdf(): void
    {
        $pdf = TCPDF::createA4();
        $pdf->addPage();

        $payment = new EsrPayment(
            mode: EsrMode::MODE_S,
            qrIban: 'CH4431999123000889012',
            iban: 'CH5800791123000889012',
        );

        $pdf->addEsrPaymentFooter($payment, $this->recipient(), Address::structured('', null, null, null, null, 'CH'));

        $out = $pdf->getOutPDFString();

        $this->assertStringStartsWith('%PDF-', $out);
        $this->assertGreaterThan(self::MIN_PLAUSIBLE_SIZE, strlen($out));

        // the two fill-in fields are placed from a measurement each; measuring must not
        // leave a page behind
        $this->assertSame(1, $pdf->getNumPages());
    }

    /**
     * Mode K renders too - it feeds different address lines into the same blocks.
     */
    public function testRendersACombinedAddressBillIntoARealPdf(): void
    {
        $pdf = TCPDF::createA4();

        $pdf->addEsrPaymentPage(
            $this->payment(199700, '210000000003139471430009017', EsrMode::MODE_K),
            Address::combined('Robert Schneider AG', 'Rue du Lac 1268', '2501 Biel', 'CH'),
            Address::combined('Pia Rutschmann', 'Grosse Marktgasse 28', '9400 Rorschach', 'CH'),
        );

        $this->assertStringStartsWith('%PDF-', $pdf->getOutPDFString());
        $this->assertSame(1, $pdf->getNumPages(), 'the page variant starts the bill on its own page');
    }

    /**
     * A fully populated block must fit the space the layout reserves for it - the cell
     * height does not clip, so anything taller would run into the rows below.
     *
     * Measure with the type size the renderer has selected at that point, not the
     * document default: the receipt is set at 8pt and the payment part at 9pt, and
     * measuring either at the default 10pt overstates it by a third.
     */
    public function testPrintedBlocksFitTheirCells(): void
    {
        $pdf = TCPDF::createA4();
        $pdf->addPage();

        $bill = $this->bill();

        $pdf->setFont('helvetica', '', EsrLayout::FONT_SIZE_RECEIPT);
        $receipt = $pdf->measureHtmlHeight(EsrHtmlBlocks::receipt($bill), EsrLayout::RECEIPT_CONTENT_WIDTH);

        $pdf->setFont('helvetica', '', EsrLayout::FONT_SIZE_PAYMENT);
        $payment = $pdf->measureHtmlHeight(EsrHtmlBlocks::payment($bill), EsrLayout::PAYMENT_INFO_WIDTH);

        $this->assertGreaterThan(0.0, $receipt);
        $this->assertGreaterThan(0.0, $payment);

        $this->assertLessThanOrEqual(
            EsrLayout::RECEIPT_INFO_HEIGHT,
            $receipt,
            sprintf('the receipt block needs %.2f mm, %.2f mm are reserved', $receipt, EsrLayout::RECEIPT_INFO_HEIGHT),
        );
        $this->assertLessThanOrEqual(
            EsrLayout::PAYMENT_INFO_HEIGHT,
            $payment,
            sprintf('the payment block needs %.2f mm, %.2f mm are reserved', $payment, EsrLayout::PAYMENT_INFO_HEIGHT),
        );
    }

    /**
     * The measurement follows the selected font. Locking this makes the dependency
     * explicit - it is easy to measure against the wrong size and conclude that a block
     * does not fit.
     */
    public function testMeasurementFollowsTheSelectedFontSize(): void
    {
        $pdf = TCPDF::createA4();
        $pdf->addPage();

        $html = EsrHtmlBlocks::receipt($this->bill());

        $pdf->setFont('helvetica', '', EsrLayout::FONT_SIZE_RECEIPT);
        $atReceiptSize = $pdf->measureHtmlHeight($html, EsrLayout::RECEIPT_CONTENT_WIDTH);

        $pdf->setFont('helvetica', '', 10.0);
        $atDefaultSize = $pdf->measureHtmlHeight($html, EsrLayout::RECEIPT_CONTENT_WIDTH);

        $this->assertGreaterThan($atReceiptSize, $atDefaultSize);
    }

    /**
     * The type sizes of chapter 3.4.
     *
     * The receipt is stated outright there - 6 pt bold headings, 8 pt values - while the
     * payment part is given as a range of 6 to 10 pt with headings 2 pt below their
     * values. Both titles are 11 pt bold.
     */
    public function testTypeSizesFollowTheStandard(): void
    {
        $this->assertSame(11.0, EsrLayout::FONT_SIZE_TITLE);

        // the receipt's sizes are prescribed exactly
        $this->assertSame(8.0, EsrLayout::FONT_SIZE_RECEIPT);
        $this->assertSame(6.0, EsrLayout::FONT_SIZE_RECEIPT_HEADING);
        $this->assertSame(6.0, EsrLayout::FONT_SIZE_RECEIPT_LABEL);

        // the payment part's are a range
        $this->assertGreaterThanOrEqual(6.0, EsrLayout::FONT_SIZE_PAYMENT_HEADING);
        $this->assertLessThanOrEqual(10.0, EsrLayout::FONT_SIZE_PAYMENT);

        // headings sit 2 pt below their values in both parts
        $this->assertSame(2.0, EsrLayout::FONT_SIZE_PAYMENT - EsrLayout::FONT_SIZE_PAYMENT_HEADING);
        $this->assertSame(2.0, EsrLayout::FONT_SIZE_RECEIPT - EsrLayout::FONT_SIZE_RECEIPT_HEADING);
        $this->assertSame(2.0, EsrLayout::FONT_SIZE_PAYMENT - EsrLayout::FONT_SIZE_PAYMENT_LABEL);
        $this->assertSame(2.0, EsrLayout::FONT_SIZE_RECEIPT - EsrLayout::FONT_SIZE_RECEIPT_LABEL);
    }

    /**
     * Why the payment part is set at 9/7 pt rather than the 10/8 pt chapter 3.4
     * recommends.
     *
     * The recommendation is qualified: "it must be ensured that all the required
     * information can be shown in the visible section". On a fully populated bill it
     * cannot be - the block overruns the height reserved for it and would collide with the
     * amount row. The smaller sizes are still inside the permitted 6 to 10 pt range.
     *
     * Should this ever start failing, the content has become shorter and the recommended
     * sizes may have become usable. That is worth checking rather than silencing.
     */
    public function testRecommendedPaymentTypeSizesWouldNotFit(): void
    {
        $pdf = TCPDF::createA4();
        $pdf->addPage();

        $html = EsrHtmlBlocks::payment($this->fullyPopulatedBill());

        $pdf->setFont('helvetica', '', EsrLayout::FONT_SIZE_PAYMENT);
        $atCurrentSize = $pdf->measureHtmlHeight($html, EsrLayout::PAYMENT_INFO_WIDTH);

        // the same block one point larger throughout, as recommended
        $recommended = str_replace(
            sprintf('font-size: %gpt', EsrLayout::FONT_SIZE_PAYMENT_HEADING),
            'font-size: 8pt',
            $html,
        );
        $pdf->setFont('helvetica', '', 10.0);
        $atRecommendedSize = $pdf->measureHtmlHeight($recommended, EsrLayout::PAYMENT_INFO_WIDTH);

        $this->assertLessThanOrEqual(
            EsrLayout::PAYMENT_INFO_HEIGHT,
            $atCurrentSize,
            sprintf('9/7 pt should fit: %.2f mm of %.2f mm', $atCurrentSize, EsrLayout::PAYMENT_INFO_HEIGHT),
        );
        $this->assertGreaterThan(
            EsrLayout::PAYMENT_INFO_HEIGHT,
            $atRecommendedSize,
            sprintf(
                '10/8 pt unexpectedly fits now (%.2f mm of %.2f mm) - reconsider using the recommended sizes',
                $atRecommendedSize,
                EsrLayout::PAYMENT_INFO_HEIGHT,
            ),
        );
    }

    /**
     * The worst realistic case: a reference, a subject and complete addresses for both
     * parties.
     */
    private function fullyPopulatedBill(): EsrBill
    {
        return EsrBill::create(
            EsrMode::MODE_S,
            EsrParty::fromAddress($this->recipient()),
            EsrParty::fromAddress($this->payer()),
            'CH4431999123000889012',
            'CH5800791123000889012',
            199700,
            '210000000003139471430009017',
            'Rechnung 2026-0042, Beratung und Umsetzung Juni',
        );
    }

    private function bill(): EsrBill
    {
        return EsrBill::create(
            EsrMode::MODE_S,
            EsrParty::fromAddress($this->recipient()),
            EsrParty::fromAddress($this->payer()),
            'CH4431999123000889012',
            'CH5800791123000889012',
            199700,
            '210000000003139471430009017',
            'Order from 15.06.2026',
        );
    }

    private function payment(?int $amount, ?string $reference, EsrMode $mode = EsrMode::MODE_S): EsrPayment
    {
        return new EsrPayment(
            mode: $mode,
            qrIban: 'CH4431999123000889012',
            iban: 'CH5800791123000889012',
            amount: $amount,
            reference: $reference,
            subject: 'Order from 15.06.2026',
        );
    }

    private function recipient(): Address
    {
        return Address::structured('Robert Schneider AG', 'Rue du Lac', '1268', '2501', 'Biel', 'CH');
    }

    private function payer(): Address
    {
        return Address::structured('Pia-Maria Rutschmann-Schnyder', 'Grosse Marktgasse', '28', '9400', 'Rorschach', 'CH');
    }
}
