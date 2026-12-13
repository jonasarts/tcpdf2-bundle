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

use jonasarts\Bundle\TCPDFBundle\TCPDF\PDFHelper;
use jonasarts\Bundle\TCPDFBundle\TCPDF\TCPDF;
use PHPUnit\Framework\TestCase;

/**
 * Which of the four bundled Helvetica faces a family/style pair ends up as in the PDF.
 *
 * Helvetica is one of the standard 14 fonts, so it is referenced by name, not embedded: the
 * `/BaseFont` the document carries is all a viewer has to go on, and only the four standard
 * names select the right face.
 */
final class FontResolutionTest extends TestCase
{
    private const array STANDARD_NAMES = [
        '' => 'Helvetica',
        'B' => 'Helvetica-Bold',
        'I' => 'Helvetica-Oblique',
        'BI' => 'Helvetica-BoldOblique',
    ];

    /**
     * Every style, in either case and order, selects its standard face.
     */
    public function testEachStyleSelectsItsStandardFace(): void
    {
        foreach (['', 'B', 'I', 'BI', 'IB', 'b', 'i', 'bi'] as $style) {
            $key = (str_contains(strtoupper($style), 'B') ? 'B' : '').(str_contains(strtoupper($style), 'I') ? 'I' : '');

            $this->assertSame([self::STANDARD_NAMES[$key]], $this->baseFontsOf('helvetica', $style), sprintf('style "%s"', $style));
        }
    }

    /**
     * `PDFHelper::FONT_BOLD` ('helveticaB') is the legacy spelling of the bold face, and
     * UPGRADE-8.0.md promises it still works: whatever the style it is combined with and
     * however it is capitalised, it must select exactly what `helvetica` plus "B" selects.
     */
    public function testTheLegacyBoldFamilyIsHelveticaBold(): void
    {
        foreach (['helveticaB', 'helveticab', 'HelveticaB', 'HELVETICAB', PDFHelper::FONT_BOLD] as $family) {
            foreach (['', 'B', 'I', 'BI', 'i'] as $style) {
                $this->assertSame(
                    $this->baseFontsOf('helvetica', 'B'.$style),
                    $this->baseFontsOf($family, $style),
                    sprintf('setFont("%s", "%s")', $family, $style),
                );
            }
        }
    }

    /**
     * The family and style the caller asked for are reported back unchanged.
     */
    public function testTheCurrentFontIsReportedAsRequested(): void
    {
        $pdf = new TCPDF();
        $pdf->setFont(PDFHelper::FONT_BOLD, '', 11);

        $this->assertSame(['family' => 'helveticaB', 'style' => '', 'size' => 11.0], $pdf->getFont());
    }

    /**
     * The `/BaseFont` names of the fonts used for text on the page.
     *
     * The document's initial font is selected before the page exists and is listed too, so
     * the page is drawn in a known face first and that one is left out.
     *
     * @return list<string>
     */
    private function baseFontsOf(string $family, string $style): array
    {
        $pdf = new TCPDF();
        $pdf->addPage();
        $pdf->setFont($family, $style, 10);
        $pdf->drawText('x', 10, 10, 20, 5);

        preg_match_all('#/BaseFont\s*/([^\s/>]+)#', $pdf->getOutPDFString(), $matches);

        $names = array_values(array_unique($matches[1]));
        $initial = array_search('Helvetica', $names, true);

        // the initial font only counts when the requested face is a different one
        if (false !== $initial && \count($names) > 1) {
            array_splice($names, $initial, 1);
        }

        return $names;
    }
}
