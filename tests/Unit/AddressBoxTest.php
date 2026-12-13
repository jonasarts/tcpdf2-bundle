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
use jonasarts\Bundle\TCPDFBundle\TCPDF\Dto\AddressBoxOptions;
use jonasarts\Bundle\TCPDFBundle\TCPDF\PDFHelper;
use jonasarts\Bundle\TCPDFBundle\Tests\Support\RecordingTCPDF;
use jonasarts\Bundle\TCPDFBundle\Tests\Support\TracingTCPDF;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Regression on the millimetre coordinates the address-box helpers place text
 * at. These are layout contracts relied on by ~120 products (window-envelope
 * and Pingen positioning), so the exact mm values are locked here.
 */
class AddressBoxTest extends TestCase
{
    private const string ADDRESS = "Robert Schneider AG\nRue du Lac 1268\n2501 Biel";

    public function testC5Left4PingenPositioning(): void
    {
        $pdf = new RecordingTCPDF();

        PDFHelper::addAddressBoxC5Left4Pingen($pdf, self::ADDRESS);

        $this->assertCount(1, $pdf->multiCellCalls);
        $this->assertCellGeometry($pdf->multiCellCalls[0], 85.5, 25.5, 22, 60);
    }

    public function testC5Right4PingenPositioning(): void
    {
        $pdf = new RecordingTCPDF();

        PDFHelper::addAddressBoxC5Right4Pingen($pdf, self::ADDRESS);

        $this->assertCount(1, $pdf->multiCellCalls);
        $this->assertCellGeometry($pdf->multiCellCalls[0], 85.5, 25.5, 118, 60);
    }

    public function testC5Positioning(): void
    {
        $pdf = new RecordingTCPDF();

        PDFHelper::addAddressBoxC5($pdf, self::ADDRESS);

        // rect 20/45/100/45 inset 5 -> 25/50/90/35, recipient offset 8 then 13
        $this->assertCount(2, $pdf->multiCellCalls);
        $this->assertCellGeometry($pdf->multiCellCalls[0], 90, 5, 25, 58);
        $this->assertCellGeometry($pdf->multiCellCalls[1], 90, 35, 25, 63);
    }

    public function testC5RightPositioning(): void
    {
        $pdf = new RecordingTCPDF();

        PDFHelper::addAddressBoxC5Right($pdf, self::ADDRESS);

        // rect 100/45/100/45 inset 5 -> 105/50/90/35
        $this->assertCount(2, $pdf->multiCellCalls);
        $this->assertCellGeometry($pdf->multiCellCalls[0], 90, 5, 105, 58);
        $this->assertCellGeometry($pdf->multiCellCalls[1], 90, 35, 105, 63);
    }

    public function testC65Positioning(): void
    {
        $pdf = new RecordingTCPDF();

        PDFHelper::addAddressBoxC65($pdf, self::ADDRESS);

        // rect 105/35/95/45 inset 5 -> 110/40/85/35
        $this->assertCount(2, $pdf->multiCellCalls);
        $this->assertCellGeometry($pdf->multiCellCalls[0], 85, 5, 110, 48);
        $this->assertCellGeometry($pdf->multiCellCalls[1], 85, 35, 110, 53);
    }

    public function testDtoAddressBoxDelegatesToSameGeometry(): void
    {
        $positional = new RecordingTCPDF();
        PDFHelper::addAddressBoxC5Left4Pingen($positional, self::ADDRESS);

        $dto = new RecordingTCPDF();
        PDFHelper::addAddressBox($dto, 'C5Left4Pingen', self::ADDRESS, new AddressBoxOptions());

        $this->assertEquals($positional->multiCellCalls, $dto->multiCellCalls);
    }

    /**
     * The "P.P." franking row, which no other test reaches.
     *
     * The expected values follow from the layout rules: the C5 window 20/45/100/45 padded
     * by 5 gives 25/50/90/35; the row is 5 mm high and underlined at its baseline; the
     * mark takes 9 mm on the left, "POST CH AG" 21 mm on the right, and the sender line
     * gets what is left (90 - 9 - 21 = 60 mm). All three sit on the bottom of the row. The
     * address below starts 5 + 3 mm down, as it does without a franking row.
     */
    public function testFrankingRowGeometry(): void
    {
        $pdf = new TracingTCPDF();
        $pdf->startTrace();

        PDFHelper::addAddressBoxC5($pdf, self::ADDRESS, ['pp' => 'P.P.', 'sender' => 'CH-2501 Biel']);

        $this->assertSame([
            'drawLine(25.000, 55.000, 115.000, 55.000, 0.250, "black")',
            'setFont("helveticaB", "", 11.000)',
            'drawMultiCell("P.P.", 25.000, 50.000, 9.000, 5.000, "L", "B", 1.000)',
            'setFont("helvetica", "", 9.000)',
            'drawMultiCell("CH-2501 Biel", 34.000, 50.000, 60.000, 5.000, "L", "B", 1.000)',
            'drawMultiCell("POST CH AG", 94.000, 50.000, 21.000, 5.000, "R", "B", 1.000)',
            'setFont("helvetica", "", 11.000)',
            'setTextColor("black")',
            'drawMultiCell("Robert Schneider AG", 25.000, 58.000, 90.000, 5.000, "L", "T", 1.000)',
            'drawMultiCell("Rue du Lac 1268\n2501 Biel", 25.000, 63.000, 90.000, 35.000, "L", "T", 1.000)',
        ], $pdf->trace);
    }

    /**
     * Without pp/sender the row is skipped entirely - but the address still starts below
     * where it would have been, so the two layouts stay aligned.
     */
    public function testFrankingRowIsSkippedWithoutOptions(): void
    {
        $pdf = new TracingTCPDF();
        $pdf->startTrace();

        PDFHelper::addAddressBoxC5($pdf, self::ADDRESS);

        $this->assertSame([], array_filter(
            $pdf->trace,
            static fn (string $call): bool => str_contains($call, 'POST CH AG') || str_starts_with($call, 'drawLine'),
        ));
    }

    /**
     * The debug frame outlines the envelope window, not the padded area the address is
     * set into. C65 used to draw the inner box because `inset()` mutated in place.
     *
     * @param array{0: float, 1: float, 2: float, 3: float} $window x, y, width, height
     */
    #[DataProvider('debugFrameProvider')]
    public function testDebugFrameOutlinesTheAddressedArea(string $format, array $window): void
    {
        $pdf = new RecordingTCPDF();

        PDFHelper::addAddressBox($pdf, $format, self::ADDRESS, new AddressBoxOptions(debug: true));

        [$x, $y, $w, $h] = $window;

        $this->assertCount(1, $pdf->rectCalls);
        $this->assertCellGeometry($pdf->rectCalls[0], $w, $h, $x, $y);
    }

    /**
     * @return iterable<string, array{0: string, 1: array{0: float, 1: float, 2: float, 3: float}}>
     */
    public static function debugFrameProvider(): iterable
    {
        yield 'C5' => ['C5', [20.0, 45.0, 100.0, 45.0]];
        yield 'C5Right' => ['C5Right', [100.0, 45.0, 100.0, 45.0]];
        yield 'C65' => ['C65', [105.0, 35.0, 95.0, 45.0]];
        yield 'C5Left4Pingen' => ['C5Left4Pingen', [22.0, 60.0, 85.5, 25.5]];
        yield 'C5Right4Pingen' => ['C5Right4Pingen', [118.0, 60.0, 85.5, 25.5]];
    }

    public function testDebugFrameIsNotDrawnByDefault(): void
    {
        $pdf = new RecordingTCPDF();

        PDFHelper::addAddressBoxC5($pdf, self::ADDRESS);

        $this->assertSame([], $pdf->rectCalls);
    }

    public function testUnknownFormatIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown address-box format "C4"');

        PDFHelper::addAddressBox(new RecordingTCPDF(), 'C4', self::ADDRESS);
    }

    /**
     * @param array{w: mixed, h: mixed, x: mixed, y: mixed} $call
     */
    private function assertCellGeometry(array $call, float $w, float $h, float $x, float $y): void
    {
        $this->assertEqualsWithDelta($w, $call['w'], 0.001, 'width');
        $this->assertEqualsWithDelta($h, $call['h'], 0.001, 'height');
        $this->assertEqualsWithDelta($x, $call['x'], 0.001, 'x');
        $this->assertEqualsWithDelta($y, $call['y'], 0.001, 'y');
    }
}
