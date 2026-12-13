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

use Closure;
use Com\Tecnick\Pdf\Image\Exception as ImageException;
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

    /**
     * An extra allowed path that does not resolve used to be dropped without a word, so a
     * typo surfaced only later, as the engine refusing to read a file. It is still dropped,
     * but raises a deprecation (silenced, as Symfony does): it throws in 9.0. An empty path
     * counts as one that does not resolve: realpath() would make it the working directory.
     *
     * Swept: a missing, an empty and a blank path, alone and between existing ones;
     * existing paths raise nothing.
     */
    public function testAnExtraAllowedPathThatDoesNotResolveIsDeprecated(): void
    {
        $message = static fn (string $path): string => sprintf('Since jonasarts/tcpdf2-bundle 8.7: the allowed path "%s" cannot be resolved and is ignored; this will throw a jonasarts\Bundle\TCPDFBundle\Exception\InvalidArgumentException in 9.0.', $path);

        foreach (['/nowhere/tcpdf2-fonts', '', ' '] as $missing) {
            foreach ([[$missing], [__DIR__, $missing, self::allowedFixtures()]] as $paths) {
                $this->assertSame([$message($missing)], $this->deprecations(static fn (): TCPDF => new TCPDF('P', 'mm', 'A4', $paths)), var_export($paths, true));
            }
        }

        $this->assertSame([], $this->deprecations(static fn (): TCPDF => new TCPDF('P', 'mm', 'A4', [__DIR__, sys_get_temp_dir()])));
        $this->assertSame([], $this->deprecations(static fn (): TCPDF => new TCPDF()));
    }

    /**
     * The extra allowed paths are what lets the engine read an application's own images,
     * fonts and PDFs: a path that resolves reaches the file sandbox, wherever it stands
     * next to one that does not.
     */
    public function testAnExtraAllowedPathReachesTheEngine(): void
    {
        $image = self::allowedFixtures().'/ch-kreuz.png';

        $this->assertImageIsRefused($image, new TCPDF());

        foreach ([[self::allowedFixtures()], ['/nowhere/tcpdf2-fonts', self::allowedFixtures()], [self::allowedFixtures(), '/nowhere/tcpdf2-fonts']] as $paths) {
            $pdf = null;
            $this->deprecations(static function () use ($paths, &$pdf): void {
                $pdf = new TCPDF('P', 'mm', 'A4', $paths);
            });
            $this->assertInstanceOf(TCPDF::class, $pdf);

            $pdf->addPage();
            $pdf->drawImage($image, 10, 10, 7, 7);

            $this->assertStringContainsString('/Subtype /Image', $pdf->getOutPDFString(), implode(', ', $paths));
        }
    }

    /**
     * realpath('') is the working directory: an empty extra path must not open it.
     */
    public function testAnEmptyExtraAllowedPathDoesNotAllowTheWorkingDirectory(): void
    {
        $cwd = (string) getcwd();
        $pdf = null;
        chdir(self::allowedFixtures());

        try {
            $this->deprecations(static function () use (&$pdf): void {
                $pdf = new TCPDF('P', 'mm', 'A4', ['']);
            });
        } finally {
            chdir($cwd);
        }

        $this->assertInstanceOf(TCPDF::class, $pdf);
        $this->assertImageIsRefused(self::allowedFixtures().'/ch-kreuz.png', $pdf);
    }

    /**
     * measureHtmlHeight() builds a probe document with this document's extra paths. It gets
     * them resolved, so a bad path is reported once, where the document is built, and not
     * again on every measurement.
     */
    public function testMeasuringDoesNotRepeatTheDeprecation(): void
    {
        $deprecations = $this->deprecations(static function (): void {
            $pdf = new TCPDF('P', 'mm', 'A4', ['/nowhere/tcpdf2-fonts', self::allowedFixtures()]);
            $pdf->addPage();
            $pdf->measureHtmlHeight('<p>one</p>', 80);
            $pdf->measureHtmlHeight('<p>two</p>', 80);
        });

        $this->assertCount(1, $deprecations);
    }

    /**
     * A directory outside the document's default allowed paths. Without "..": the engine
     * compares the path of a file as given with the allowed paths.
     */
    private const INSUPPRESSIBLE_LEVELS = \E_ERROR | \E_PARSE | \E_CORE_ERROR | \E_COMPILE_ERROR | \E_USER_ERROR | \E_RECOVERABLE_ERROR;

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

    /**
     * The deprecations raised while $call ran. Each must be an E_USER_DEPRECATED raised
     * silenced (with `@`), as Symfony does, so it reaches the deprecation log and not the
     * output.
     *
     * @return list<string>
     */
    private function deprecations(Closure $call): array
    {
        $raised = [];
        set_error_handler(static function (int $level, string $message) use (&$raised): bool {
            // `@` leaves only the levels it cannot suppress; not error_reporting() &
            // E_USER_DEPRECATED, because PHPUnit lowers the level while a test runs
            $raised[] = [$level, 0 === (error_reporting() & ~self::INSUPPRESSIBLE_LEVELS), $message];

            return true;
        });

        try {
            $call();
        } finally {
            restore_error_handler();
        }

        $messages = [];
        foreach ($raised as [$level, $silenced, $message]) {
            $this->assertSame(\E_USER_DEPRECATED, $level, $message);
            $this->assertTrue($silenced, 'not silenced: '.$message);
            $messages[] = $message;
        }

        return $messages;
    }
}
