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
use jonasarts\Bundle\TCPDFBundle\TCPDF\PDFHelper;
use jonasarts\Bundle\TCPDFBundle\TCPDF\TCPDF;
use jonasarts\Bundle\TCPDFBundle\Tests\Support\TracingTCPDF;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The drawing primitives themselves, plus the small helpers that sit on top of them.
 *
 * Where the effect is observable as further calls (the corner marks are eight lines) it is
 * asserted exactly; where it only reaches the content stream it is asserted through the
 * produced document.
 */
final class DrawingPrimitivesTest extends TestCase
{
    /**
     * The corner marks are 3 x 3 mm at 0.75 pt, as the QR-bill Style Guide states them
     * ("Präzise Masse für Leerfelder"), drawn inwards from each corner. For a 40x30
     * rectangle at 10/20 that pins every one of the eight segments.
     */
    public function testCornerRectDrawsEightSegmentsInwards(): void
    {
        $pdf = new TracingTCPDF();
        $pdf->startTrace();

        $pdf->drawCornerRect(10, 20, 40, 30);

        $this->assertSame([
            // top left
            'drawLine(10.000, 20.000, 13.000, 20.000, 0.265, "black")',
            'drawLine(10.000, 20.000, 10.000, 23.000, 0.265, "black")',
            // top right
            'drawLine(47.000, 20.000, 50.000, 20.000, 0.265, "black")',
            'drawLine(50.000, 20.000, 50.000, 23.000, 0.265, "black")',
            // bottom left
            'drawLine(10.000, 50.000, 13.000, 50.000, 0.265, "black")',
            'drawLine(10.000, 47.000, 10.000, 50.000, 0.265, "black")',
            // bottom right
            'drawLine(47.000, 50.000, 50.000, 50.000, 0.265, "black")',
            'drawLine(50.000, 47.000, 50.000, 50.000, 0.265, "black")',
        ], $pdf->trace);
    }

    /**
     * The helper on PDFHelper forwards to the primitive unchanged.
     */
    public function testHelperCornerRectMatchesThePrimitive(): void
    {
        $viaHelper = new TracingTCPDF();
        $viaHelper->startTrace();
        PDFHelper::drawCornerRect($viaHelper, 10, 20, 40, 30);

        $viaPrimitive = new TracingTCPDF();
        $viaPrimitive->startTrace();
        $viaPrimitive->drawCornerRect(10, 20, 40, 30);

        $this->assertSame($viaPrimitive->trace, $viaHelper->trace);
    }

    /**
     * Documented guarantee: measuring runs on a throwaway document, so nothing of it
     * reaches this one.
     *
     * Compared against a separately built, identical document rather than against this one
     * before and after — `getOutPDFString()` is not idempotent, it grows a little on every
     * call, so a before/after comparison on a single document proves nothing. Each
     * document here is serialised exactly once.
     */
    public function testMeasureHtmlHeightLeavesTheDocumentUntouched(): void
    {
        $measured = TCPDF::createA4();
        $measured->addPage();
        $measured->drawText('Grüezi', 20, 20, 50, 5);
        $measured->measureHtmlHeight('<h1>Konto / Zahlbar an</h1><p>Some rather long content here</p>', 50);
        $measured->measureHtmlHeight('<p>and again</p>', 85);

        $untouched = TCPDF::createA4();
        $untouched->addPage();
        $untouched->drawText('Grüezi', 20, 20, 50, 5);

        $this->assertSame(
            $this->withoutIdentity($untouched->getOutPDFString()),
            $this->withoutIdentity($measured->getOutPDFString()),
        );
        $this->assertSame(1, $measured->getNumPages(), 'the probe page must not survive');
    }

    /**
     * Blanks the trailer's /ID, the XMP document/instance UUIDs and the timestamps (the
     * Info dictionary's /CreationDate and /ModDate, the XMP dates). They identify the
     * document instance or the second it was built in, so two documents built across a
     * second boundary differ in them; none of them says anything about the content, which
     * is what this comparison is about.
     */
    private function withoutIdentity(string $pdf): string
    {
        $pdf = (string) preg_replace('/\/ID \[[^\]]*\]/', '/ID [ ]', $pdf);

        $pdf = (string) preg_replace('/uuid:[0-9a-f-]{36}/', 'uuid:', $pdf);
        $pdf = (string) preg_replace('/\(D:\d{14}[^)]*\)/', '(D:)', $pdf);

        return (string) preg_replace('#<xmp:(\w+Date)>[^<]*</xmp:\1>#', '<xmp:$1></xmp:$1>', $pdf);
    }

    public function testMeasureHtmlHeightGrowsWithContent(): void
    {
        $pdf = TCPDF::createA4();
        $pdf->addPage();

        $short = $pdf->measureHtmlHeight('<p>one line</p>', 50);
        $long = $pdf->measureHtmlHeight('<p>one line</p><p>two</p><p>three</p><p>four</p>', 50);

        $this->assertGreaterThan(0.0, $short);
        $this->assertGreaterThan($short, $long);
    }

    public function testMeasureHtmlHeightIsNeverNegative(): void
    {
        $pdf = TCPDF::createA4();
        $pdf->addPage();

        $this->assertGreaterThanOrEqual(0.0, $pdf->measureHtmlHeight('', 50));
    }

    public function testDrawImageRejectsAFileItCannotMeasure(): void
    {
        $pdf = TCPDF::createA4();
        $pdf->addPage();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unable to read image dimensions from');

        $pdf->drawImage(__FILE__, 10, 10, 20);
    }

    /**
     * Each primitive must actually reach the content stream. Compared against the same
     * document without the call, so compression cannot mask an omission.
     */
    #[DataProvider('primitiveProvider')]
    public function testPrimitiveReachesTheContentStream(callable $draw): void
    {
        $untouched = TCPDF::createA4();
        $untouched->addPage();

        $baseline = strlen($untouched->getOutPDFString());

        $pdf = TCPDF::createA4();
        $pdf->addPage();
        $draw($pdf);

        $this->assertGreaterThan($baseline, strlen($pdf->getOutPDFString()));
    }

    /**
     * @return iterable<string, array{0: callable}>
     */
    public static function primitiveProvider(): iterable
    {
        yield 'drawText' => [static fn (TCPDF $p) => $p->drawText('Grüezi mitenand', 20, 20, 60, 5)];
        yield 'drawMultiCell' => [static fn (TCPDF $p) => $p->drawMultiCell("eins\nzwei\ndrei", 20, 20, 60, 20)];
        yield 'drawLine' => [static fn (TCPDF $p) => $p->drawLine(10, 10, 200, 10)];
        yield 'drawRect' => [static fn (TCPDF $p) => $p->drawRect(10, 10, 100, 50)];
        yield 'drawCornerRect' => [static fn (TCPDF $p) => $p->drawCornerRect(10, 10, 100, 50)];
        yield 'setTextColor' => [static fn (TCPDF $p) => $p->setTextColor('cmyk(0,0,0,80)')];
        yield 'drawQrCode' => [static fn (TCPDF $p) => $p->drawQrCode('SPC', 10, 10)];
        yield 'addHTMLCell' => [static fn (TCPDF $p) => $p->addHTMLCell('<p>Konto / Zahlbar an</p>', 10, 10, 50, 20)];
        yield 'drawImage, height from aspect ratio' => [static fn (TCPDF $p) => $p->drawImage(TCPDF::imagesPath().'/ch-kreuz.png', 10, 10, 7)];
        yield 'drawImage, explicit height' => [static fn (TCPDF $p) => $p->drawImage(TCPDF::imagesPath().'/schere.png', 10, 10, 5, 5)];
    }

    public function testDifferentQrDataYieldsDifferentContent(): void
    {
        $first = TCPDF::createA4();
        $first->addPage();
        $first->drawQrCode('SPC-one', 10, 10);

        $second = TCPDF::createA4();
        $second->addPage();
        $second->drawQrCode('SPC-two-with-more-payload', 10, 10);

        $this->assertNotSame($first->getOutPDFString(), $second->getOutPDFString());
    }

    /**
     * The three faces are selected in turn and the regular one stays active, as the legacy
     * AddFont() sequence left it.
     */
    public function testDefaultFontsLeaveTheRegularFaceSelected(): void
    {
        $pdf = new TracingTCPDF();
        $pdf->startTrace();

        PDFHelper::addDefaultFonts($pdf);

        $this->assertSame([
            'setFont("helveticaB", "B", 10.000)',
            'setFont("helvetica", "", 10.000)',
            'setFont("helvetica", "", 10.000)',
        ], $pdf->trace);

        $this->assertSame(['family' => 'helvetica', 'style' => '', 'size' => 10.0], $pdf->getFont());
    }

    /**
     * The document method is the helper, called on itself.
     */
    public function testDocumentDefaultFontsAreTheHelpers(): void
    {
        $viaHelper = new TracingTCPDF();
        $viaHelper->startTrace();
        PDFHelper::addDefaultFonts($viaHelper);

        $viaDocument = new TracingTCPDF();
        $viaDocument->startTrace();
        $viaDocument->addDefaultFonts();

        $this->assertNotSame([], $viaDocument->trace);
        $this->assertSame($viaHelper->trace, $viaDocument->trace);
    }

    /**
     * The debug grid steps across and down the page in 10 mm squares.
     *
     * The top row runs one square past the right edge. `getPageWidth()` reports
     * 210.00014 mm rather than 210 - the page size makes a round trip through points - so
     * the loop's `x < width` still holds at x = 210. Harmless in a debug overlay, and
     * asserted here so it is a known quantity rather than a surprise.
     */
    public function testDebugGridCoversThePage(): void
    {
        $pdf = new TracingTCPDF();
        $pdf->addPage();
        $pdf->startTrace();

        // addDebugGrid() takes the document by reference (TCPDF &$pdf); hand it a copy of
        // the handle, so $pdf keeps its TracingTCPDF type for the assertions
        $document = $pdf;
        PDFHelper::addDebugGrid($document);

        $this->assertCount(22 + 30, $pdf->trace);
        $this->assertSame('drawRect(0.000, 0.000, 10.000, 10.000, 0.250, "black")', $pdf->trace[0]);
        $this->assertSame('drawRect(200.000, 0.000, 10.000, 10.000, 0.250, "black")', $pdf->trace[20]);
        $this->assertSame('drawRect(210.000, 0.000, 10.000, 10.000, 0.250, "black")', $pdf->trace[21]);
        $this->assertSame('drawRect(0.000, 0.000, 10.000, 10.000, 0.250, "black")', $pdf->trace[22]);
        $this->assertSame('drawRect(0.000, 290.000, 10.000, 10.000, 0.250, "black")', $pdf->trace[51]);
    }

    /**
     * The convenience methods on the document delegate to the static helpers unchanged.
     *
     * @param callable(TCPDF): void $viaDocument
     * @param callable(TCPDF): void $viaHelper
     */
    #[DataProvider('addressBoxWrapperProvider')]
    public function testDocumentAddressBoxWrappersMatchTheHelpers(callable $viaDocument, callable $viaHelper): void
    {
        $document = new TracingTCPDF();
        $document->startTrace();
        $viaDocument($document);

        $helper = new TracingTCPDF();
        $helper->startTrace();
        $viaHelper($helper);

        $this->assertSame($helper->trace, $document->trace);
        $this->assertNotSame([], $document->trace);
    }

    /**
     * @return iterable<string, array{0: callable, 1: callable}>
     */
    public static function addressBoxWrapperProvider(): iterable
    {
        $address = "Robert Schneider AG\nRue du Lac 1268\n2501 Biel";
        $pp = ['pp' => 'P.P.', 'sender' => 'CH-2501 Biel'];

        yield 'C5' => [
            static fn (TCPDF $p) => $p->addAddressBoxC5($address, $pp),
            static fn (TCPDF $p) => PDFHelper::addAddressBoxC5($p, $address, $pp),
        ];
        yield 'C5Right' => [
            static fn (TCPDF $p) => $p->addAddressBoxC5Right($address, $pp),
            static fn (TCPDF $p) => PDFHelper::addAddressBoxC5Right($p, $address, $pp),
        ];
        yield 'C65' => [
            static fn (TCPDF $p) => $p->addAddressBoxC65($address, $pp),
            static fn (TCPDF $p) => PDFHelper::addAddressBoxC65($p, $address, $pp),
        ];
        yield 'C5Left4Pingen' => [
            static fn (TCPDF $p) => $p->addAddressBoxC5Left4Pingen($address),
            static fn (TCPDF $p) => PDFHelper::addAddressBoxC5Left4Pingen($p, $address),
        ];
        yield 'C5Right4Pingen' => [
            static fn (TCPDF $p) => $p->addAddressBoxC5Right4Pingen($address),
            static fn (TCPDF $p) => PDFHelper::addAddressBoxC5Right4Pingen($p, $address),
        ];
    }
}
