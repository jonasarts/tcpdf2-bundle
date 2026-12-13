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
use ReflectionProperty;

/**
 * The $subsetFonts constructor flag has to reach the parent constructor, which builds the font
 * stack from it. Assigning the inherited property afterwards compiles, runs, and does nothing —
 * the stack already exists — so the flag would silently be a no-op. That is the regression these
 * tests exist for, and nothing about the rendered page reveals it: the flag only changes how much
 * of the font program travels in the file.
 *
 * **Why these assert the engine's state and not the embedded glyphs.** Subsetting only applies to
 * `TrueTypeUnicode` faces; `Load::setName()` forces it off for `Core`, `Type1` and `TrueType`,
 * because a font that is never embedded has nothing to subset. The four faces this bundle ships
 * are Core Helvetica, so with them the flag is *correctly* without effect end to end, and an
 * assertion on the output would pass whatever the constructor did with it. Proving the effect
 * needs a Unicode TTF, which the bundle deliberately does not carry.
 */
class FontSubsettingTest extends TestCase
{
    public function testSubsettingIsOffByDefault(): void
    {
        $this->assertFalse($this->subsetStateOf(new TCPDF()));
    }

    public function testSubsettingIsOffWhenDeclined(): void
    {
        $this->assertFalse($this->subsetStateOf(new TCPDF('P', 'mm', 'A4', [], false)));
    }

    public function testSubsettingReachesTheEngineWhenRequested(): void
    {
        $this->assertTrue($this->subsetStateOf(new TCPDF('P', 'mm', 'A4', [], true)));
    }

    /**
     * A document built with the flag on still renders. Core faces ignore subsetting, so this is
     * the guarantee that asking for it costs nothing when it cannot apply.
     */
    public function testASubsettingDocumentStillRenders(): void
    {
        $pdf = new TCPDF('P', 'mm', 'A4', [], true);
        $pdf->addPage();
        $pdf->setFont('helvetica', 'B', 11);
        $pdf->drawText('Subsetting', 20, 20, 80, 5);

        $this->assertStringStartsWith('%PDF-', $pdf->getOutPDFString());
    }

    /**
     * The subsetting state the engine itself holds — the inherited property the parent
     * constructor set, not the constructor argument echoed back by this bundle.
     */
    private function subsetStateOf(TCPDF $pdf): bool
    {
        return (bool) (new ReflectionProperty($pdf, 'subsetfont'))->getValue($pdf);
    }
}
