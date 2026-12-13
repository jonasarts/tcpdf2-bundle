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
     * but raises a deprecation (silenced, as Symfony does): it throws in 9.0.
     *
     * Swept: a missing path alone and between existing ones; existing paths raise nothing.
     */
    public function testAnExtraAllowedPathThatDoesNotResolveIsDeprecated(): void
    {
        $missing = '/nowhere/tcpdf2-fonts';
        $message = 'Since jonasarts/tcpdf2-bundle 8.7: the allowed path "/nowhere/tcpdf2-fonts" cannot be resolved and is ignored; this will throw a jonasarts\Bundle\TCPDFBundle\Exception\InvalidArgumentException in 9.0.';

        foreach ([[$missing], [__DIR__, $missing, sys_get_temp_dir()]] as $paths) {
            $this->assertSame([$message], $this->deprecations(static fn (): TCPDF => new TCPDF('P', 'mm', 'A4', $paths)), implode(', ', $paths));
        }

        $this->assertSame([], $this->deprecations(static fn (): TCPDF => new TCPDF('P', 'mm', 'A4', [__DIR__, sys_get_temp_dir()])));
        $this->assertSame([], $this->deprecations(static fn (): TCPDF => new TCPDF()));
    }

    /**
     * @return list<string> the E_USER_DEPRECATED messages raised while $call ran
     */
    private function deprecations(Closure $call): array
    {
        $messages = [];
        set_error_handler(static function (int $level, string $message) use (&$messages): bool {
            $messages[] = $message;

            return true;
        }, \E_USER_DEPRECATED);

        try {
            $call();
        } finally {
            restore_error_handler();
        }

        return $messages;
    }
}
