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

use jonasarts\Bundle\TCPDFBundle\TCPDF\Dto\Address;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Dto\EsrPayment;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Enum\EsrMode;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Esr\EsrLayout;
use jonasarts\Bundle\TCPDFBundle\TCPDF\PDFHelper;
use jonasarts\Bundle\TCPDFBundle\TCPDF\TCPDF;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Lines of the information blocks too wide for their column are broken - between words
 * where possible, inside a word where a single word is wider than the column.
 *
 * Swept over every length a field may have, in the widest glyph and in words: no drawn
 * line may be wider than its column, and the broken lines must still carry every
 * character of the value, in order.
 *
 * What this does not cover is the height the extra lines take - see the reserved-height
 * test in EsrRenderingTest.
 */
final class EsrLineBreakTest extends TestCase
{
    /**
     * Measuring and the column widths are in millimetres; allow for float noise only.
     */
    private const EPSILON = 0.001;

    /**
     * @param callable(int): string $subjectOfLength
     */
    #[DataProvider('textShapeProvider')]
    public function testTheSubjectIsBrokenToTheColumnWithoutLosingText(callable $subjectOfLength): void
    {
        for ($length = 1; $length <= 140; ++$length) {
            $subject = $subjectOfLength($length);
            $pdf = $this->render($subject, 'Robert Schneider AG');

            $this->assertLinesFitTheirColumn($pdf, sprintf('subject of %d', $length));
            $this->assertSame(
                $this->withoutSpaces($subject),
                $this->withoutSpaces(implode('', $this->linesBetween($pdf, 'Zusätzliche Informationen', 'Zahlbar durch'))),
                sprintf('subject of %d', $length),
            );
        }
    }

    /**
     * The name appears in both columns; the receipt's is the narrower one.
     *
     * @param callable(int): string $nameOfLength
     */
    #[DataProvider('textShapeProvider')]
    public function testTheNameIsBrokenToBothColumnsWithoutLosingText(callable $nameOfLength): void
    {
        for ($length = 1; $length <= 70; ++$length) {
            $name = $nameOfLength($length);
            $pdf = $this->render('', $name);

            $this->assertLinesFitTheirColumn($pdf, sprintf('name of %d', $length));

            foreach ([EsrLayout::OUTER_BORDER, EsrLayout::PAYMENT_INFO_X] as $column) {
                // the account line precedes the name, the street line follows it
                $lines = $this->linesBetween($pdf, 'Konto / Zahlbar an', 'Rue du Lac 1268', $column);
                array_shift($lines);

                $this->assertSame($this->withoutSpaces($name), $this->withoutSpaces(implode('', $lines)), sprintf('name of %d at x=%.1f', $length, $column));
            }
        }
    }

    /**
     * @return iterable<string, array{0: callable(int): string}>
     */
    public static function textShapeProvider(): iterable
    {
        // the widest glyph, one unbreakable word: broken inside the word only
        yield 'one word' => [static fn (int $length): string => str_repeat('W', $length)];
        // words of varying length: broken between words only
        yield 'words' => [static fn (int $length): string => rtrim(substr(str_repeat('Wohnbau Genossenschaft am See ', 6), 0, $length))];
        // a long word among short ones: both, and the break after a split word
        yield 'mixed' => [static fn (int $length): string => rtrim(substr('Rechnung '.str_repeat('W', 60).' vom 15.11.2026 '.str_repeat('Objekt ', 10), 0, $length))];
    }

    /**
     * @return TCPDF&object{lines: list<array{text: string, x: float, width: float, measured: float}>}
     */
    private function render(string $subject, string $name): TCPDF
    {
        $pdf = new class extends TCPDF {
            /** @var list<array{text: string, x: float, width: float, measured: float}> */
            public array $lines = [];

            #[Override]
            public function drawText(string $text, float $x, float $y, float $width = 0, float $height = 0, string $align = 'L'): void
            {
                // measured here, in the font the renderer selected for this line
                $this->lines[] = ['text' => $text, 'x' => $x, 'width' => $width, 'measured' => $this->measureTextWidth($text)];
            }

            #[Override]
            public function drawQrCode(string $data, float $x, float $y, float $size = 46.0, string $errorCorrection = 'M'): void
            {
            }

            #[Override]
            public function drawImage(string $file, float $x, float $y, float $width, ?float $height = null): void
            {
            }
        };
        $pdf->addPage();

        PDFHelper::addEsrPayment(
            $pdf,
            new EsrPayment(
                mode: EsrMode::MODE_S,
                qrIban: 'CH4431999123000889012',
                iban: 'CH5800791123000889012',
                amount: 199700,
                reference: '210000000003139471430009017',
                subject: $subject,
            ),
            Address::structured($name, 'Rue du Lac', '1268', '2501', 'Biel', 'CH'),
            Address::structured('Pia Rutschmann', 'Grosse Marktgasse', '28', '9400', 'Rorschach', 'CH'),
        );

        return $pdf;
    }

    /**
     * Every line of the two information columns fits the width it was drawn into.
     *
     * @param TCPDF&object{lines: list<array{text: string, x: float, width: float, measured: float}>} $pdf
     */
    private function assertLinesFitTheirColumn(TCPDF $pdf, string $case): void
    {
        $checked = 0;

        foreach ($pdf->lines as $line) {
            if (!\in_array(round($line['x'], 3), [EsrLayout::OUTER_BORDER, EsrLayout::PAYMENT_INFO_X], true)) {
                continue;
            }

            ++$checked;
            $this->assertLessThanOrEqual(
                $line['width'] + self::EPSILON,
                $line['measured'],
                sprintf('%s: "%s" is %.2f mm wide in a %.2f mm column', $case, $line['text'], $line['measured'], $line['width']),
            );
        }

        $this->assertGreaterThan(0, $checked, $case);
    }

    /**
     * The lines drawn in a column strictly between two marker lines.
     *
     * @param TCPDF&object{lines: list<array{text: string, x: float, width: float, measured: float}>} $pdf
     *
     * @return list<string>
     */
    private function linesBetween(TCPDF $pdf, string $from, string $to, float $column = EsrLayout::PAYMENT_INFO_X): array
    {
        $lines = [];
        $inside = false;

        foreach ($pdf->lines as $line) {
            if (round($line['x'], 3) !== $column) {
                continue;
            }

            if ($inside && $line['text'] === $to) {
                break;
            }

            if ($inside) {
                $lines[] = $line['text'];
            }

            $inside = $inside || $line['text'] === $from;
        }

        return $lines;
    }

    private function withoutSpaces(string $text): string
    {
        return str_replace(' ', '', $text);
    }
}
