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

use jonasarts\Bundle\TCPDFBundle\TCPDF\Dto\Address;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Dto\EsrPayment;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Enum\EsrMode;
use jonasarts\Bundle\TCPDFBundle\TCPDF\TCPDF;
use jonasarts\Bundle\TCPDFBundle\Tests\Support\InvoicePdf;
use PHPUnit\Framework\TestCase;

/**
 * TCPDF is a documented extension point (docs/02-basic-usage.md, "Extending the service"):
 * the example subclass there must work as written - its own constructor, a footer through
 * registerFooter(), an added method, and the bundle's helpers on top.
 */
final class ExtensionPointTest extends TestCase
{
    public function testTheDocumentedSubclassRendersItsOwnAndTheBundlesContent(): void
    {
        $pdf = new InvoicePdf();
        $pdf->addPage();
        $pdf->addLetterhead('Muster AG');
        $pdf->addEsrPaymentFooter(
            new EsrPayment(mode: EsrMode::MODE_S, qrIban: 'CH4431999123000889012', iban: 'CH5800791123000889012', amount: 199700, reference: '210000000003139471430009017'),
            Address::structured('Muster AG', 'Rue du Lac', '1268', '2501', 'Biel', 'CH'),
            Address::structured('Pia Rutschmann', 'Grosse Marktgasse', '28', '9400', 'Rorschach', 'CH'),
        );

        $out = $pdf->getOutPDFString();

        $this->assertInstanceOf(TCPDF::class, $pdf);
        $this->assertStringStartsWith('%PDF-', $out);
        // text is written as literal strings into the uncompressed-or-not content stream;
        // decode the streams so the assertion does not depend on compression
        $text = $this->contentStreams($out);
        $this->assertStringContainsString('Muster AG', $text);
        $this->assertStringContainsString('Page 1', $text);
        $this->assertStringContainsString('Zahlteil', $text);
    }

    /**
     * The factories build the base class, not the subclass they are called on - the docs
     * say so, and tell subclasses to use their own constructor.
     */
    public function testTheFactoriesReturnTheBaseClass(): void
    {
        $this->assertSame(TCPDF::class, InvoicePdf::createA4()::class);
    }

    private function contentStreams(string $pdf): string
    {
        $text = '';
        preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $matches);
        foreach ($matches[1] as $stream) {
            $inflated = @gzuncompress($stream);
            $text .= false === $inflated ? $stream : $inflated;
        }

        return $text;
    }
}
