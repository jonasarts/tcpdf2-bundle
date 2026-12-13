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
use jonasarts\Bundle\TCPDFBundle\TCPDF\Dto\Address;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Dto\EsrPayment;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Enum\EsrMode;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Esr\EsrLayout;
use jonasarts\Bundle\TCPDFBundle\TCPDF\PDFHelper;
use jonasarts\Bundle\TCPDFBundle\TCPDF\TCPDF;
use jonasarts\Bundle\TCPDFBundle\Tests\Support\TracingTCPDF;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Renders complete QR-bills through the real engine.
 *
 * The counterpart to `EsrLayoutTest`: that one records the drawing calls against a test
 * double and asserts the choreography — which call, in which order, with which
 * millimetres. It deliberately stubs `drawQrCode()` and `drawImage()`, so it would stay
 * green even if neither worked.
 *
 * This test performs the choreography for real: the barcode is generated and the two
 * assets are embedded. It also checks what the choreography alone cannot say — that the
 * information blocks stay inside the height reserved for them, and that their line
 * advances are the ones calibrated against the Style Guide's reference layout.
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
     * The outer print border defaults to the prescribed 5 mm, which gives the receipt the
     * 52 mm content column the Style Guide's dimensioned drawing states.
     */
    public function testOuterBorderDefaultsToThePrescribedFiveMillimetres(): void
    {
        $pdf = new TracingTCPDF();

        $this->assertSame(5.0, $pdf->getEsrOuterBorder());
        $this->assertSame(52.0, EsrLayout::receiptContentWidth($pdf->getEsrOuterBorder()));
        $this->assertSame(87.0, EsrLayout::paymentInfoWidth($pdf->getEsrOuterBorder()));
    }

    /**
     * Widening the border moves the text inwards for printers whose non-printable edge
     * would cut the receipt off, and narrows the columns by the same amount.
     */
    public function testWideningTheOuterBorderMovesTheTextInwards(): void
    {
        $pdf = new TracingTCPDF();
        $pdf->setEsrOuterBorder(7.0);
        $pdf->addPage();
        $pdf->startTrace();

        PDFHelper::addEsrPayment(
            $pdf,
            $this->payment(199700, '210000000003139471430009017'),
            $this->recipient(),
            $this->payer(),
        );

        $this->assertContains('drawText("Empfangsschein", 7.000, 197.000, 50.000, 4.000, "L")', $pdf->trace);
        $this->assertContains('drawImage("schere.png", 7.000, 187.000, 5.000, null)', $pdf->trace);
    }

    /**
     * The prescribed fill-in fields keep their position whatever the border is - their
     * sizes are fixed, so they stay anchored to the part's 5 mm margin.
     */
    public function testFillInFieldsIgnoreTheOuterBorder(): void
    {
        $traces = [];

        foreach ([5.0, 7.0] as $border) {
            $pdf = new TracingTCPDF();
            $pdf->setEsrOuterBorder($border);
            $pdf->addPage();
            $pdf->startTrace();

            $pdf->drawCornerRect(EsrLayout::MARGIN, 100, EsrLayout::RECEIPT_PAYER_BOX_WIDTH, EsrLayout::RECEIPT_PAYER_BOX_HEIGHT);

            $traces[] = $pdf->trace;
        }

        $this->assertSame($traces[0], $traces[1]);
        $this->assertStringStartsWith('drawLine(5.000,', $traces[0][0]);
    }

    #[DataProvider('rejectedBorderProvider')]
    public function testOuterBorderOutsideTheAcceptedRangeIsRejected(float $border): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('outer border must be between 5 and 7 mm');

        (new TracingTCPDF())->setEsrOuterBorder($border);
    }

    /**
     * @return iterable<string, array{0: float}>
     */
    public static function rejectedBorderProvider(): iterable
    {
        yield 'below the prescribed margin' => [4.9];
        // from 8.13 mm the receipt's "Währung" runs into the "Betrag" label of a bill
        // without an amount; 7 mm keeps a millimetre between them
        yield 'just past the maximum' => [7.01];
        yield 'the former maximum' => [15.0];
        // every comparison with NaN is false, so a range check written as "reject if
        // below or above" lets it through
        yield 'not a number' => [\NAN];
        yield 'infinite' => [\INF];
    }

    /**
     * Where the corner-marked amount fields sit on a bill without an amount.
     *
     * The Style Guide's amountless example (page 23, drawn 1:1) starts the receipt's
     * 30 x 10 mm field level with the "Währung / Betrag" line and the payment part's
     * 40 x 15 mm field a line lower, beside "CHF" — measured there as 0.62 mm and 4.43 mm
     * below the label's cap height. Rendered, this layout lands within 0.15 mm of both.
     */
    public function testAmountFieldsSitWhereTheStyleGuidePutsThem(): void
    {
        $pdf = new TracingTCPDF();
        $pdf->addPage();
        $pdf->startTrace();

        PDFHelper::addEsrPayment(
            $pdf,
            new EsrPayment(mode: EsrMode::MODE_S, qrIban: 'CH4431999123000889012', iban: 'CH5800791123000889012'),
            $this->recipient(),
            $this->payer(),
        );

        $labelRow = null;
        $boxTops = [];

        foreach ($pdf->trace as $call) {
            if (1 === preg_match('/^drawText\("Währung", [\d.]+, ([\d.]+),/', $call, $m)) {
                $labelRow ??= (float) $m[1];
            }

            // the first arm of each amount field carries its top edge; those two x are
            // unique to them - the payer fields sit at 5 mm and 118 mm
            if (1 === preg_match('/^drawLine\((27|78)\.000, ([\d.]+),/', $call, $m)) {
                $boxTops[$m[1]] ??= (float) $m[2];
            }
        }

        $receiptBoxTop = $boxTops['27'] ?? null;
        $paymentBoxTop = $boxTops['78'] ?? null;
        $this->assertNotNull($labelRow);
        $this->assertNotNull($receiptBoxTop, 'receipt amount field drawn');
        $this->assertNotNull($paymentBoxTop, 'payment amount field drawn');

        $this->assertSame(
            EsrLayout::RECEIPT_AMOUNT_BOX_OFFSET_Y,
            round($receiptBoxTop - $labelRow, 2),
            'the receipt field starts level with the label row',
        );
        $this->assertSame(
            EsrLayout::PAYMENT_AMOUNT_BOX_OFFSET_Y,
            round($paymentBoxTop - $labelRow, 2),
            'the payment field starts a line lower, beside "CHF"',
        );
    }

    /**
     * The air below the "Währung / Betrag" labels and below a "Zahlbar durch" heading.
     *
     * Both were once set with the tighter advance an information block uses between its
     * heading and its values, which left the values and the fill-in fields visibly close
     * to their labels. Page 23 of the Style Guide, drawn 1:1, puts them further down:
     * 3.18 mm and 3.89 mm from label to value, 3.56 mm and 4.49 mm from heading to field,
     * measured from cap height to cap height and to the field's stroke.
     *
     * Those are rendered distances, so they cannot be asserted on the draw calls directly
     * - the engine sets a smaller type a little lower within its line, and a label is two
     * points below its value here. What the trace does show is the step the renderer asks
     * for, which is 0.21 of the type size short of the rendered figure for the labels and
     * 0.66 short for the fields; the demo bill confirms the rendered result to 0.05 mm.
     */
    public function testLabelsAndFieldsAreNotSetTightAgainstTheirValues(): void
    {
        $pdf = new TracingTCPDF();
        $pdf->addPage();
        $pdf->startTrace();

        PDFHelper::addEsrPayment(
            $pdf,
            new EsrPayment(mode: EsrMode::MODE_S, qrIban: 'CH4431999123000889012', iban: 'CH5800791123000889012'),
            $this->recipient(),
            // no payer, so both parts carry the fill-in field this test is about
            Address::structured('', null, null, null, null, 'CH'),
        );

        $labelRows = [];
        $valueRows = [];
        $headingRows = [];
        $fieldTops = [];

        foreach ($pdf->trace as $call) {
            if (1 === preg_match('/^drawText\("Währung", ([\d.]+), ([\d.]+),/', $call, $m)) {
                $labelRows[$m[1]] ??= (float) $m[2];
            }

            if (1 === preg_match('/^drawText\("CHF", ([\d.]+), ([\d.]+),/', $call, $m)) {
                $valueRows[$m[1]] ??= (float) $m[2];
            }

            if (1 === preg_match('/^drawText\("Zahlbar durch \(Name\/Adresse\)", ([\d.]+), ([\d.]+),/', $call, $m)) {
                $headingRows[$m[1]] ??= (float) $m[2];
            }

            // the payer fields are the only corner marks at the two text borders
            if (1 === preg_match('/^drawLine\((5\.000|118\.000), ([\d.]+), (?:8|121)\.000,/', $call, $m)) {
                $fieldTops[$m[1]] ??= (float) $m[2];
            }
        }

        // spelled out rather than recomputed from the ratios, so that changing one is a
        // failure to argue with rather than a test that quietly follows along
        foreach (['5.000' => 3.104, '67.000' => 3.881] as $x => $expected) {
            $this->assertArrayHasKey($x, $valueRows);
            $this->assertSame(
                $expected,
                round($valueRows[$x] - $labelRows[$x], 3),
                sprintf('"CHF" sits a full line below its label at x %s', $x),
            );
        }

        foreach (['5.000' => 4.374, '118.000' => 5.468] as $x => $expected) {
            $fieldTop = $fieldTops[$x] ?? null;
            $this->assertNotNull($fieldTop, sprintf('payer field drawn at x %s', $x));
            $this->assertSame(
                $expected,
                round($fieldTop - $headingRows[$x], 3),
                sprintf('the payer field clears its heading at x %s', $x),
            );
        }
    }

    /**
     * The type sizes of chapter 3.4.
     *
     * The receipt is stated outright there - 6 pt bold headings, 8 pt values - while the
     * payment part is given as a range of 6 to 10 pt with headings 2 pt below their
     * values, 10/8 pt recommended. Both titles are 11 pt bold.
     */
    public function testTypeSizesFollowTheStandard(): void
    {
        $this->assertSame(11.0, EsrLayout::FONT_SIZE_TITLE);

        // the receipt's sizes are prescribed exactly
        $this->assertSame(8.0, EsrLayout::FONT_SIZE_RECEIPT);
        $this->assertSame(6.0, EsrLayout::FONT_SIZE_RECEIPT_HEADING);
        $this->assertSame(6.0, EsrLayout::FONT_SIZE_RECEIPT_LABEL);

        // the payment part follows the recommendation inside the permitted range
        $this->assertSame(10.0, EsrLayout::FONT_SIZE_PAYMENT);
        $this->assertSame(8.0, EsrLayout::FONT_SIZE_PAYMENT_HEADING);
        $this->assertGreaterThanOrEqual(6.0, EsrLayout::FONT_SIZE_PAYMENT_HEADING);
        $this->assertLessThanOrEqual(10.0, EsrLayout::FONT_SIZE_PAYMENT);

        // headings sit 2 pt below their values in both parts
        $this->assertSame(2.0, EsrLayout::FONT_SIZE_PAYMENT - EsrLayout::FONT_SIZE_PAYMENT_HEADING);
        $this->assertSame(2.0, EsrLayout::FONT_SIZE_RECEIPT - EsrLayout::FONT_SIZE_RECEIPT_HEADING);
        $this->assertSame(2.0, EsrLayout::FONT_SIZE_PAYMENT - EsrLayout::FONT_SIZE_PAYMENT_LABEL);
        $this->assertSame(2.0, EsrLayout::FONT_SIZE_RECEIPT - EsrLayout::FONT_SIZE_RECEIPT_LABEL);
    }

    /**
     * The information blocks must stay inside the height each part reserves for them - the
     * text is drawn, not clipped, so anything longer runs into the amount row.
     *
     * Measured on a fully populated bill through the recorded draw calls, which carry the
     * millimetre position of every line.
     */
    #[DataProvider('infoColumnProvider')]
    public function testInfoBlocksStayInsideTheirReservedHeight(float $columnX, float $blocksTop, float $reserved): void
    {
        $pdf = new TracingTCPDF();
        $pdf->addPage();
        $pdf->startTrace();

        PDFHelper::addEsrPayment(
            $pdf,
            $this->payment(199700, '210000000003139471430009017'),
            $this->recipient(),
            $this->payer(),
        );

        $rows = array_filter($this->drawnRowsAt($pdf, $columnX), static fn (float $y): bool => $y >= $blocksTop);

        if ([] === $rows) {
            $this->fail('nothing drawn below the blocks');
        }

        $used = max($rows) - $blocksTop;

        $this->assertLessThanOrEqual(
            $reserved,
            $used,
            sprintf('the blocks occupy %.2f mm of the %.2f mm reserved', $used, $reserved),
        );
    }

    /**
     * @return iterable<string, array{0: float, 1: float, 2: float}>
     */
    public static function infoColumnProvider(): iterable
    {
        yield 'receipt' => [
            EsrLayout::OUTER_BORDER,
            EsrLayout::TOP + EsrLayout::MARGIN + EsrLayout::TITLE_HEIGHT,
            EsrLayout::RECEIPT_INFO_HEIGHT,
        ];
        yield 'payment part' => [
            EsrLayout::PAYMENT_INFO_X,
            EsrLayout::TOP + EsrLayout::MARGIN,
            EsrLayout::PAYMENT_INFO_HEIGHT,
        ];
    }

    /**
     * The advances between the lines of the information blocks, as the Style Guide's
     * reference layout sets them: a heading and its first value are one line apart, values
     * follow at the normal line advance, and the air sits between blocks.
     *
     * The ratios are what the renderer asks for; the rendered result was measured against
     * the reference layout and matches it to within 0.02 pt.
     */
    public function testInfoBlockAdvancesAreTheOnesCalibratedAgainstTheReference(): void
    {
        $pdf = new TracingTCPDF();
        $pdf->addPage();
        $pdf->startTrace();

        PDFHelper::addEsrPayment(
            $pdf,
            $this->payment(199700, '210000000003139471430009017'),
            $this->recipient(),
            $this->payer(),
        );

        $rows = $this->drawnRowsAt($pdf, EsrLayout::PAYMENT_INFO_X);
        $advances = [];
        for ($i = 1, $n = \count($rows); $i < $n; ++$i) {
            $advances[] = round($rows[$i] - $rows[$i - 1], 3);
        }

        $pt = static fn (float $ratio): float => round($ratio * EsrLayout::FONT_SIZE_PAYMENT * EsrLayout::PT_TO_MM, 3);

        $this->assertContains($pt(EsrLayout::HEADING_ADVANCE_RATIO), $advances, 'heading to first value');
        $this->assertContains($pt(EsrLayout::LINE_ADVANCE_RATIO), $advances, 'value to value');
        $this->assertContains(
            round($pt(EsrLayout::LINE_ADVANCE_RATIO) + $pt(EsrLayout::BLOCK_GAP_RATIO), 3),
            $advances,
            'last value to next heading',
        );
    }

    /**
     * The y positions of the information-block lines drawn in one column, in order.
     *
     * @return list<float>
     */
    private function drawnRowsAt(TracingTCPDF $pdf, float $columnX): array
    {
        $rows = [];

        // The receipt's amount section shares its column, and is drawn right after the
        // blocks, so scanning stops there. The payment part's column carries nothing else.
        $stopAtAmountRow = EsrLayout::OUTER_BORDER === $columnX;

        foreach ($pdf->trace as $call) {
            if ($stopAtAmountRow && str_contains($call, '"Währung')) {
                break;
            }

            if (1 === preg_match('/^drawText\(".*", '.sprintf('%.3f', $columnX).', ([\d.]+),/', $call, $m)) {
                $rows[] = (float) $m[1];
            }
        }

        sort($rows);

        return $rows;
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
