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

use Closure;
use jonasarts\Bundle\TCPDFBundle\Exception\InvalidArgumentException;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Dto\Address;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Dto\EsrPayment;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Esr\EsrLayout;
use jonasarts\Bundle\TCPDFBundle\TCPDF\PDFHelper;
use jonasarts\Bundle\TCPDFBundle\TCPDF\TCPDF;
use jonasarts\Bundle\TCPDFBundle\Tests\Support\CollectsDeprecations;
use jonasarts\Bundle\TCPDFBundle\Tests\Support\TracingTCPDF;
use jonasarts\SwissQrBill\Party\AddressType;
use PHPUnit\Framework\TestCase;
use ReflectionClassConstant;

/**
 * Where the bill lands on the page.
 *
 * The QR-bill is 210 x 105 mm. On every paper size and orientation that holds it, it sits
 * at the bottom edge of the page, left-aligned: it is the bill drawn on A4 portrait, moved
 * down (or up) by the difference in page height, and nothing else changes. A page narrower
 * than 210 mm cannot hold it; drawing it there is deprecated and throws in 9.0.
 *
 * Swept over the document's own format list and both orientations, through every entry
 * point that draws on the current page or starts its own.
 */
final class EsrPlacementTest extends TestCase
{
    use CollectsDeprecations;

    /**
     * The arguments of the traced calls that are y coordinates, by position.
     */
    private const array Y_ARGUMENTS = [
        'drawLine' => [1, 3],
        'drawRect' => [1],
        'drawText' => [2],
        'drawMultiCell' => [2],
        'drawImage' => [2],
        'drawQrCode' => [2],
        'addHTMLCell' => [2],
    ];

    public function testTheBillSitsLeftAlignedAtTheBottomOfEveryPageThatHoldsIt(): void
    {
        // each entry point against itself on A4 portrait: the page variant's own addPage()
        // restores the font, which the trace shows
        $references = [];
        foreach ($this->entryPoints() as $name => $call) {
            $references[$name] = $this->drawn('A4', 'P', $call);
            $this->assertContains('drawLine(0.000, 192.000, 210.000, 192.000, 0.250, "black")', $references[$name], $name.': the A4 reference is not at the bottom of the page');
        }

        $swept = [];
        foreach ($this->pages() as [$format, $orientation, $width, $height]) {
            if ($width < EsrLayout::A4_WIDTH) {
                continue;
            }

            foreach ($this->entryPoints() as $name => $call) {
                $case = sprintf('%s on %s %s', $name, $format, $orientation);
                $trace = [];
                $deprecations = $this->deprecations(function () use ($format, $orientation, $call, &$trace): void {
                    $trace = $this->drawn($format, $orientation, $call);
                });

                $this->assertSame([], $deprecations, $case);
                $this->assertMovedDown($references[$name], $trace, $height - EsrLayout::A4_HEIGHT, $case);
            }

            $swept[] = $format.' '.$orientation;
        }

        $this->assertSame(['A3 P', 'A3 L', 'A4 P', 'A4 L', 'A5 L'], $swept);
    }

    /**
     * A page narrower than the bill would cut it off: every entry point rejects it, before
     * anything is drawn or a page is started.
     */
    public function testABillOnAPageNarrowerThanItIsRejected(): void
    {
        $swept = [];
        foreach ($this->pages() as [$format, $orientation, $width]) {
            if ($width >= EsrLayout::A4_WIDTH) {
                continue;
            }

            foreach ($this->entryPoints() as $name => $call) {
                $case = sprintf('%s on %s %s', $name, $format, $orientation);
                $pdf = new TracingTCPDF($orientation, 'mm', $format);
                $pdf->addPage();
                $pdf->startTrace();

                try {
                    $call($pdf);
                    $this->fail($case.' drew the bill');
                } catch (InvalidArgumentException $e) {
                    $this->assertSame(sprintf('A QR-bill needs a page 210 mm wide; this one is %s mm wide and would cut it off.', $width), $e->getMessage(), $case);
                }

                $this->assertSame([], $pdf->trace, $case);
                $this->assertSame(1, $pdf->getNumPages(), $case);
            }

            $swept[] = $format.' '.$orientation;
        }

        $this->assertSame(['A5 P', 'A6 P', 'A6 L'], $swept);
    }

    /**
     * @param Closure(TracingTCPDF): void $call
     *
     * @return list<string> the trace of the bill, on the page it was drawn on
     */
    private function drawn(string $format, string $orientation, Closure $call): array
    {
        $pdf = new TracingTCPDF($orientation, 'mm', $format);
        $pdf->addPage();
        $pdf->startTrace();

        $call($pdf);

        return $pdf->trace;
    }

    /**
     * Every format the document offers, in both orientations, with its size in mm.
     *
     * @return list<array{string, string, float, float}>
     */
    private function pages(): array
    {
        $formats = (new ReflectionClassConstant(TCPDF::class, 'FORMATS'))->getValue();
        $this->assertIsArray($formats);

        $pages = [];
        foreach ($formats as $format => $size) {
            $this->assertIsString($format);
            $this->assertIsArray($size);
            [$short, $long] = $size;
            $this->assertIsFloat($short);
            $this->assertIsFloat($long);

            $pages[] = [$format, 'P', $short, $long];
            $pages[] = [$format, 'L', $long, $short];
        }

        return $pages;
    }

    /**
     * The entry points that draw the bill on the current page or on one they start.
     *
     * @return array<string, Closure(TracingTCPDF): void>
     */
    private function entryPoints(): array
    {
        $payment = new EsrPayment(
            mode: AddressType::STRUCTURED,
            qrIban: 'CH4431999123000889012',
            iban: 'CH5800791123000889012',
            amount: 199700,
            reference: '210000000003139471430009017',
            subject: 'Order from 15.06.2026',
        );
        $recipient = Address::structured('Robert Schneider AG', 'Rue du Lac', '1268', '2501', 'Biel', 'CH');
        $payer = Address::structured('Pia Rutschmann', 'Grosse Marktgasse', '28', '9400', 'Rorschach', 'CH');

        return [
            // without the optional break: the bill goes onto the page under test
            'addEsrPaymentFooter()' => static fn (TracingTCPDF $pdf) => $pdf->addEsrPaymentFooter($payment, $recipient, $payer, false),
            'addEsrPaymentPage()' => static fn (TracingTCPDF $pdf) => $pdf->addEsrPaymentPage($payment, $recipient, $payer),
            'PDFHelper::addEsrPayment()' => static fn (TracingTCPDF $pdf) => PDFHelper::addEsrPayment($pdf, $payment, $recipient, $payer),
        ];
    }

    /**
     * $trace is $reference with every y coordinate moved by $dy, and nothing else changed.
     *
     * The traces carry three decimals, so a moved coordinate may differ in the last one.
     *
     * @param list<string> $reference
     * @param list<string> $trace
     */
    private function assertMovedDown(array $reference, array $trace, float $dy, string $case): void
    {
        $this->assertCount(\count($reference), $trace, $case);

        foreach ($reference as $i => $expected) {
            [$name, $expectedArguments] = $this->call($expected);
            [$actualName, $actualArguments] = $this->call($trace[$i]);
            $context = sprintf('%s, call %d: %s', $case, $i, $trace[$i]);
            $this->assertSame($name, $actualName, $context);
            $this->assertCount(\count($expectedArguments), $actualArguments, $context);

            $positions = self::Y_ARGUMENTS[$name] ?? [];
            foreach ($expectedArguments as $position => $argument) {
                if (\in_array($position, $positions, true)) {
                    $this->assertEqualsWithDelta((float) $argument + $dy, (float) $actualArguments[$position], 0.0011, $context);
                } else {
                    $this->assertSame($argument, $actualArguments[$position], $context);
                }
            }
        }
    }

    /**
     * @return array{string, list<string>} the name and the arguments of a traced call
     */
    private function call(string $call): array
    {
        if (1 !== preg_match('/^(\w+)\((.*)\)$/s', $call, $parts)) {
            $this->fail('not a traced call: '.$call);
        }

        // a JSON string, which may contain commas, or a bare value
        preg_match_all('/"(?:[^"\\\\]|\\\\.)*"|[^,\s][^,]*/', $parts[2], $arguments);

        return [$parts[1], $arguments[0]];
    }
}
