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

use Com\Tecnick\Pdf\Tcpdf as BaseTcpdf;
use jonasarts\Bundle\TCPDFBundle\Exception\InvalidArgumentException;
use jonasarts\Bundle\TCPDFBundle\TCPDF\TCPDF;
use PHPUnit\Framework\TestCase;

/**
 * Pure unit tests for the TCPDF service subclass — no Kernel required.
 */
class TCPDFTest extends TestCase
{
    public function testClass(): void
    {
        $pdf = new TCPDF();

        $this->assertInstanceOf(TCPDF::class, $pdf);
        $this->assertInstanceOf(BaseTcpdf::class, $pdf);
    }

    public function testStartsWithoutAPage(): void
    {
        $pdf = new TCPDF();

        $this->assertSame(0, $pdf->getNumPages());
    }

    public function testAddPageUsesTheConstructorFormat(): void
    {
        $pdf = new TCPDF('P', 'mm', 'A5');
        $pdf->addPage();

        $this->assertSame(1, $pdf->getNumPages());
        $this->assertEqualsWithDelta(148.0, $pdf->getPageWidth(), 0.01);
        $this->assertEqualsWithDelta(210.0, $pdf->getPageHeight(), 0.01);
    }

    public function testDefaultFontIsSelected(): void
    {
        $pdf = new TCPDF();

        $this->assertSame(
            ['family' => 'helvetica', 'style' => '', 'size' => 10.0],
            $pdf->getFont(),
        );
    }

    public function testSetFontIsRemembered(): void
    {
        $pdf = new TCPDF();
        $pdf->addPage();

        $pdf->setFont('helvetica', 'B', 12.5);

        $this->assertSame(
            ['family' => 'helvetica', 'style' => 'B', 'size' => 12.5],
            $pdf->getFont(),
        );
    }

    /**
     * A new page resets the graphics state, so the selected font has to be re-applied.
     */
    public function testFontSurvivesAPageBreak(): void
    {
        $pdf = new TCPDF();
        $pdf->addPage();
        $pdf->setFont('helvetica', 'B', 12.5);

        $pdf->addPage();

        $this->assertSame(
            ['family' => 'helvetica', 'style' => 'B', 'size' => 12.5],
            $pdf->getFont(),
        );
    }

    public function testRejectsUnknownOrientation(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown page orientation "X"');

        new TCPDF('X');
    }

    public function testRejectsUnknownFormat(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown page format "A9"');

        new TCPDF('P', 'mm', 'A9');
    }

    public function testProducesAPdf(): void
    {
        $pdf = new TCPDF();
        $pdf->addPage();
        $pdf->drawText('Grüezi', 20, 20, 50, 5);

        $out = $pdf->getOutPDFString();

        $this->assertStringStartsWith('%PDF-', $out);
    }

    /**
     * The bundled Helvetica metrics must ship - without them nothing renders, and the
     * upstream package only generates its own via a `make fonts` build step.
     */
    public function testBundledFontsArePresent(): void
    {
        foreach (['helvetica', 'helveticab', 'helveticai', 'helveticabi'] as $font) {
            $this->assertFileExists(TCPDF::fontsPath().'/'.$font.'.json');
        }
    }
}
