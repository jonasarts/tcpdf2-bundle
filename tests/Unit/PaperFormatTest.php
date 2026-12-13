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

use Com\Tecnick\Pdf\Tcpdf as BaseTcpdf;
use jonasarts\Bundle\TCPDFBundle\TCPDF\TCPDF;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The createA3/A4/A5/A6 factories must produce pages with the ISO 216 portrait
 * dimensions. getPageWidth()/getPageHeight() report the document unit (mm) directly.
 */
class PaperFormatTest extends TestCase
{
    /**
     * @param array{0: int, 1: int} $expectedMm [width, height] in millimetres
     */
    #[DataProvider('paperProvider')]
    public function testPaperFactory(string $factory, array $expectedMm): void
    {
        /** @var TCPDF $pdf */
        $pdf = TCPDF::{$factory}();
        $pdf->addPage();

        $this->assertEqualsWithDelta($expectedMm[0], $pdf->getPageWidth(), 0.01, 'width');
        $this->assertEqualsWithDelta($expectedMm[1], $pdf->getPageHeight(), 0.01, 'height');
    }

    /**
     * Landscape swaps the two dimensions.
     *
     * @param array{0: int, 1: int} $expectedMm [width, height] in millimetres, portrait
     */
    #[DataProvider('paperProvider')]
    public function testPaperFactoryLandscape(string $factory, array $expectedMm): void
    {
        /** @var TCPDF $pdf */
        $pdf = TCPDF::{$factory}('L');
        $pdf->addPage();

        $this->assertEqualsWithDelta($expectedMm[1], $pdf->getPageWidth(), 0.01, 'width');
        $this->assertEqualsWithDelta($expectedMm[0], $pdf->getPageHeight(), 0.01, 'height');
    }

    /**
     * @return iterable<string, array{string, array{0: int, 1: int}}>
     */
    public static function paperProvider(): iterable
    {
        yield 'A3' => ['createA3', [297, 420]];
        yield 'A4' => ['createA4', [210, 297]];
        yield 'A5' => ['createA5', [148, 210]];
        yield 'A6' => ['createA6', [105, 148]];
    }

    public function testFactoriesReturnTcpdfInstances(): void
    {
        $this->assertInstanceOf(TCPDF::class, TCPDF::createA4());
        $this->assertInstanceOf(BaseTcpdf::class, TCPDF::createA4());
    }
}
