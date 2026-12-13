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

use Com\Tecnick\Pdf\Image\Exception as ImageException;
use Com\Tecnick\Pdf\Tcpdf as BaseTcpdf;
use jonasarts\Bundle\TCPDFBundle\Exception\InvalidArgumentException;
use jonasarts\Bundle\TCPDFBundle\TCPDF\TCPDF;
use jonasarts\Bundle\TCPDFBundle\Tests\Support\CollectsDeprecations;
use PHPUnit\Framework\TestCase;

/**
 * Pure unit tests for the TCPDF service subclass — no Kernel required.
 */
class TCPDFTest extends TestCase
{
    use CollectsDeprecations;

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

    /**
     * An extra allowed path that does not resolve is rejected, so a typo shows where the
     * document is built and not as the engine refusing to read a file later. An empty path
     * counts as one that does not resolve: realpath() would make it the working directory.
     *
     * Swept: a missing, an empty and a blank path, alone and between existing ones;
     * existing paths are accepted.
     */
    public function testAnExtraAllowedPathThatDoesNotResolveIsRejected(): void
    {
        foreach (['/nowhere/tcpdf2-fonts', '', ' '] as $missing) {
            foreach ([[$missing], [__DIR__, $missing, self::allowedFixtures()]] as $paths) {
                try {
                    new TCPDF('P', 'mm', 'A4', $paths);
                    $this->fail(var_export($paths, true).' was accepted');
                } catch (InvalidArgumentException $e) {
                    $this->assertSame(sprintf('The allowed path "%s" cannot be resolved.', $missing), $e->getMessage(), var_export($paths, true));
                }
            }
        }

        $this->assertInstanceOf(TCPDF::class, new TCPDF('P', 'mm', 'A4', [__DIR__, sys_get_temp_dir()]));
    }

    /**
     * The extra allowed paths are what lets the engine read an application's own images,
     * fonts and PDFs: a path that resolves reaches the file sandbox.
     */
    public function testAnExtraAllowedPathReachesTheEngine(): void
    {
        $image = self::allowedFixtures().'/ch-kreuz.png';

        $this->assertImageIsRefused($image, new TCPDF());

        foreach ([[self::allowedFixtures()], [__DIR__, self::allowedFixtures()], [self::allowedFixtures(), __DIR__]] as $paths) {
            $pdf = new TCPDF('P', 'mm', 'A4', $paths);
            $pdf->addPage();
            $pdf->drawImage($image, 10, 10, 7, 7);

            $this->assertStringContainsString('/Subtype /Image', $pdf->getOutPDFString(), implode(', ', $paths));
        }
    }

    /**
     * measureHtmlHeight() builds a probe document with this document's extra paths, already
     * resolved: measuring works with them and raises nothing.
     */
    public function testMeasuringWorksWithExtraAllowedPaths(): void
    {
        $pdf = new TCPDF('P', 'mm', 'A4', [self::allowedFixtures()]);
        $pdf->addPage();

        $this->assertSame([], $this->deprecations(static function () use ($pdf): void {
            $pdf->measureHtmlHeight('<p>one</p>', 80);
            $pdf->measureHtmlHeight('<p>two</p>', 80);
        }));
    }

    /**
     * A directory outside the document's default allowed paths. Without "..": the engine
     * compares the path of a file as given with the allowed paths.
     */
    private static function allowedFixtures(): string
    {
        return \dirname(__DIR__).'/fixtures/allowed';
    }

    private function assertImageIsRefused(string $image, TCPDF $pdf): void
    {
        $pdf->addPage();

        try {
            $pdf->drawImage($image, 10, 10, 7, 7);
            $this->fail(sprintf('"%s" was read, though not in an allowed path', $image));
        } catch (ImageException $imageException) {
            $this->assertSame('Unable to read image file: '.$image, $imageException->getMessage());
        }
    }
}
