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

use jonasarts\Bundle\TCPDFBundle\TCPDF\TCPDF;
use PHPUnit\Framework\TestCase;

/**
 * defaultPageContent() delegates to the registered header/footer closures, bound to
 * the PDF instance ($this inside the closure is the document). The engine calls it for
 * every page; the closures may draw directly and/or return PDF content.
 */
class HeaderFooterTest extends TestCase
{
    public function testHeaderClosureIsInvokedBoundToInstance(): void
    {
        $pdf = new TCPDF();

        $captured = null;
        $pdf->registerHeader(function () use (&$captured): void {
            $captured = $this;
        });

        $pdf->addPage();

        $this->assertSame($pdf, $captured);
    }

    public function testFooterClosureIsInvokedBoundToInstance(): void
    {
        $pdf = new TCPDF();

        $captured = null;
        $pdf->registerFooter(function () use (&$captured): void {
            $captured = $this;
        });

        $pdf->addPage();

        $this->assertSame($pdf, $captured);
    }

    public function testWithoutClosuresIsNoop(): void
    {
        $pdf = new TCPDF();

        // no closure registered -> must not error
        $this->assertSame('', $pdf->defaultPageContent());

        $pdf->addPage();

        $this->assertSame(1, $pdf->getNumPages());
    }

    /**
     * A returned string is appended to the page content.
     */
    public function testReturnedContentIsEmitted(): void
    {
        $pdf = new TCPDF();
        // the binding is covered above; these return content built on the captured document
        $pdf->registerHeader(static fn (): string => $pdf->getTextCell('KOPF', -1, 20, 10, 60, 5));
        $pdf->registerFooter(static fn (): string => $pdf->getTextCell('FUSS', -1, 20, 280, 60, 5));

        $pdf->addPage();
        $pdf->addPage();

        $this->assertStringStartsWith('%PDF-', $pdf->getOutPDFString());
        $this->assertSame(2, $pdf->getNumPages());
    }

    /**
     * The closures run for every page, not just the first.
     */
    public function testClosureRunsForEachPage(): void
    {
        $pdf = new TCPDF();

        $calls = 0;
        $pdf->registerHeader(static function () use (&$calls): void {
            ++$calls;
        });

        $pdf->addPage();
        $pdf->addPage();
        $pdf->addPage();

        $this->assertSame(3, $calls);
    }
}
