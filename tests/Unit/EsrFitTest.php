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
use jonasarts\Bundle\TCPDFBundle\TCPDF\Esr\EsrLayout;
use jonasarts\Bundle\TCPDFBundle\TCPDF\PDFHelper;
use jonasarts\Bundle\TCPDFBundle\Tests\Support\MeasuringTCPDF;
use jonasarts\SwissQrBill\Party\AddressType;
use jonasarts\SwissQrBill\Payload;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Long values must not run out of the information section.
 *
 * Implementation Guidelines 2.3 give the order of measures. Chapter 3.4 lets the payment
 * part's headings and values range from 6 to 10 pt, headings 2 pt below their values and
 * the "Amount" headings the same size as the "Details" ones; the receipt is fixed at 6/8 pt.
 * Chapter 3.5.4 / 3.6.2 then allow the names to be truncated and require shortened
 * additional information to end in "...".
 *
 * So: the payment part shrinks first, as a whole, down to 8/6 pt; only what still does not
 * fit is shortened.
 */
final class EsrFitTest extends TestCase
{
    private const string ELLIPSIS = '...';

    /**
     * Swept over every length up to each field's maximum (name and street 70, town 35,
     * building number and postal code 16, message 140), in three text shapes, with and
     * without a payer.
     *
     * @param callable(int): string $text
     */
    #[DataProvider('textShapeProvider')]
    public function testLongValuesStayInsideTheInformationSection(callable $text): void
    {
        for ($length = 0; $length <= 70; ++$length) {
            foreach ([true, false] as $withPayer) {
                $subject = $text(2 * $length);
                $pdf = $this->render($text, $length, $withPayer);
                $case = sprintf('length %d, %s payer', $length, $withPayer ? 'with' : 'without');

                foreach ($this->columns() as $part => [$x, $top, $reserved]) {
                    $lines = $this->infoLines($pdf, $x);
                    $this->assertNotSame([], $lines, $case);

                    $last = $lines[\count($lines) - 1];
                    $bottom = $last['y'] + EsrLayout::LINE_ADVANCE_RATIO * $last['size'] * EsrLayout::PT_TO_MM - $top;
                    $this->assertLessThanOrEqual($reserved, $bottom, sprintf('%s, %s: the blocks reach %.2f mm of the %.2f mm reserved', $case, $part, $bottom, $reserved));

                    foreach ($lines as $line) {
                        $this->assertLessThanOrEqual($line['width'] + 0.001, $line['measured'], sprintf('%s, %s: "%s" is wider than its column', $case, $part, $line['text']));
                    }
                }

                $this->assertNoTextIsWiderThanItsBox($pdf, $case);
                $this->assertFontSizesFollowChapter34($pdf, $case);
                $this->assertShortenedOnlyAtTheSmallestSize($pdf, $case);
                $this->assertShortenedMessageEndsInAnEllipsis($pdf, $subject, $case);
            }
        }
    }

    /**
     * @return iterable<string, array{0: callable(int): string}>
     */
    public static function textShapeProvider(): iterable
    {
        yield 'widest glyph' => [static fn (int $length): string => str_repeat('W', $length)];
        yield 'words' => [static fn (int $length): string => rtrim(substr(str_repeat('Wohnbau Genossenschaft am See ', 6), 0, $length))];
        yield 'narrow' => [static fn (int $length): string => str_repeat('il ', intdiv($length, 3)).str_repeat('i', $length % 3)];
    }

    /**
     * A realistic bill that is a little too long at 10 pt is set smaller, not shortened.
     */
    public function testTheFontShrinksBeforeAnythingIsShortened(): void
    {
        $subject = 'Rechnung 2026-004711 vom 15.11.2026, Kundennummer 100234, Objekt Bahnhofstrasse 12a, Nebenkostenabrechnung 2025/2026 gemäss Beilage';
        $pdf = new MeasuringTCPDF();
        $pdf->addPage();

        PDFHelper::addEsrPayment(
            $pdf,
            $this->payment($subject),
            Address::structured('Wohnbaugenossenschaft Zürcher Oberland und Umgebung', 'Untere Bahnhofstrasse', '12a', '8340', 'Hinwil', 'CH'),
            Address::structured('Wohnbaugenossenschaft Zürcher Oberland und Umgebung', 'Untere Bahnhofstrasse', '12a', '8340', 'Hinwil', 'CH'),
        );

        $values = array_values(array_filter($this->infoLines($pdf, EsrLayout::PAYMENT_INFO_X), static fn (array $line): bool => !$line['bold']));

        $this->assertLessThan(EsrLayout::FONT_SIZE_PAYMENT, $values[0]['size']);
        $this->assertSame(str_replace(' ', '', $subject), str_replace(' ', '', implode('', $this->messageLines($pdf))));

        foreach ($values as $line) {
            $this->assertStringEndsNotWith(self::ELLIPSIS, $line['text']);
        }
    }

    /**
     * Every text of the bill - labels and titles included - fits the box it is drawn into,
     * at whatever outer border and with or without an amount. A box narrower than its text
     * makes the engine break the word ("Währu" / "ng").
     */
    public function testNoTextIsWiderThanItsBox(): void
    {
        for ($border = EsrLayout::OUTER_BORDER_MIN; $border <= EsrLayout::OUTER_BORDER_MAX; $border += 0.5) {
            // the largest amount is the widest text of the amount columns
            foreach ([199700, Payload::MAX_AMOUNT, null] as $amount) {
                $pdf = new MeasuringTCPDF();
                $pdf->setEsrOuterBorder($border);
                $pdf->addPage();

                PDFHelper::addEsrPayment(
                    $pdf,
                    new EsrPayment(mode: AddressType::STRUCTURED, qrIban: 'CH4431999123000889012', iban: 'CH5800791123000889012', amount: $amount, reference: '210000000003139471430009017', subject: 'Order from 15.06.2026'),
                    Address::structured('Robert Schneider AG', 'Rue du Lac', '1268', '2501', 'Biel', 'CH'),
                    Address::structured('Pia Rutschmann', 'Grosse Marktgasse', '28', '9400', 'Rorschach', 'CH'),
                );

                $this->assertNoTextIsWiderThanItsBox($pdf, sprintf('border %.1f mm, %s', $border, null === $amount ? 'no amount' : 'amount'));
            }
        }
    }

    /**
     * No two texts of the bill touch, at any accepted outer border, with or without amount
     * and payer: texts sharing a line keep at least 1 mm between them.
     *
     * The border moves the receipt's text column, while the "Betrag" label of a bill without
     * an amount stays where the Style Guide puts it (17.3 mm) - which is what bounds the
     * border.
     */
    public function testNoTwoTextsOverlapAtAnyAcceptedBorder(): void
    {
        $borders = range(EsrLayout::OUTER_BORDER_MIN, EsrLayout::OUTER_BORDER_MAX, 0.25);

        foreach ($borders as $border) {
            foreach ([199700, null] as $amount) {
                foreach ([true, false] as $withPayer) {
                    $pdf = new MeasuringTCPDF();
                    $pdf->setEsrOuterBorder($border);
                    $pdf->addPage();

                    PDFHelper::addEsrPayment(
                        $pdf,
                        new EsrPayment(mode: AddressType::STRUCTURED, qrIban: 'CH4431999123000889012', iban: 'CH5800791123000889012', amount: $amount, reference: '210000000003139471430009017', subject: 'Order from 15.06.2026'),
                        Address::structured('Robert Schneider AG', 'Rue du Lac', '1268', '2501', 'Biel', 'CH'),
                        $withPayer ? Address::structured('Pia Rutschmann', 'Grosse Marktgasse', '28', '9400', 'Rorschach', 'CH') : Address::structured('', null, null, null, null, 'CH'),
                    );

                    $case = sprintf('border %.2f mm, %s, %s payer', $border, null === $amount ? 'no amount' : 'amount', $withPayer ? 'with' : 'without');
                    $this->assertNoTwoTextsTouch($pdf, $case);
                }
            }
        }
    }

    private function assertNoTwoTextsTouch(MeasuringTCPDF $pdf, string $case): void
    {
        $extents = array_map(static function (array $line): array {
            // right-aligned texts end at their box's right edge
            $start = str_ends_with($line['text'], ' ') ? $line['x'] + $line['width'] - $line['measured'] : $line['x'];

            return [$line['text'], $start, $start + $line['measured'], $line['y'], $line['y'] + $line['size'] * EsrLayout::PT_TO_MM];
        }, $pdf->lines);

        foreach ($extents as $i => [$text, $left, $right, $top, $bottom]) {
            foreach (\array_slice($extents, $i + 1) as [$otherText, $otherLeft, $otherRight, $otherTop, $otherBottom]) {
                $sameLine = $top < $otherBottom && $otherTop < $bottom;
                $gap = max($otherLeft - $right, $left - $otherRight);

                if ($sameLine) {
                    $this->assertGreaterThanOrEqual(1.0, $gap, sprintf('%s: "%s" and "%s" are %.2f mm apart', $case, trim($text), trim($otherText), $gap));
                }
            }
        }
    }

    private function assertNoTextIsWiderThanItsBox(MeasuringTCPDF $pdf, string $case): void
    {
        foreach ($pdf->lines as $line) {
            if ($line['width'] > 0) {
                $this->assertLessThanOrEqual($line['width'] + 0.001, $line['measured'], sprintf('%s: "%s" at %.1f pt is %.2f mm wide in a %.2f mm box', $case, $line['text'], $line['size'], $line['measured'], $line['width']));
            }
        }
    }

    private function assertFontSizesFollowChapter34(MeasuringTCPDF $pdf, string $case): void
    {
        // payment part: one value size V in 8..10 pt, every heading - "Amount" included - at V - 2
        $payment = [...$this->infoLines($pdf, EsrLayout::PAYMENT_INFO_X), ...$pdf->linesAt(EsrLayout::RECEIPT_WIDTH + EsrLayout::MARGIN), ...$pdf->linesAt(EsrLayout::PAYMENT_AMOUNT_X), ...$pdf->linesAt(EsrLayout::PAYMENT_EMPTY_AMOUNT_LABEL_X)];
        $payment = array_filter($payment, static fn (array $line): bool => 'Zahlteil' !== $line['text']);

        $values = array_unique(array_map(static fn (array $line): float => $line['size'], array_filter($payment, static fn (array $line): bool => !$line['bold'])));
        $headings = array_unique(array_map(static fn (array $line): float => $line['size'], array_filter($payment, static fn (array $line): bool => $line['bold'])));

        $this->assertCount(1, $values, $case.': payment values in one size');
        $this->assertCount(1, $headings, $case.': payment headings in one size');

        $value = reset($values);
        $this->assertGreaterThanOrEqual(8.0, $value, $case);
        $this->assertLessThanOrEqual(10.0, $value, $case);
        $this->assertSame($value - 2, reset($headings), $case);

        // receipt: fixed 8 / 6 pt
        foreach ($this->infoLines($pdf, EsrLayout::OUTER_BORDER) as $line) {
            $this->assertSame($line['bold'] ? 6.0 : 8.0, $line['size'], $case.': receipt "'.$line['text'].'"');
        }
    }

    private function assertShortenedOnlyAtTheSmallestSize(MeasuringTCPDF $pdf, string $case): void
    {
        foreach ($this->infoLines($pdf, EsrLayout::PAYMENT_INFO_X) as $line) {
            if (str_ends_with($line['text'], self::ELLIPSIS)) {
                $this->assertSame(8.0, $line['size'], $case.': shortened before the font reached its minimum');
            }
        }
    }

    private function assertShortenedMessageEndsInAnEllipsis(MeasuringTCPDF $pdf, string $subject, string $case): void
    {
        $lines = $this->messageLines($pdf);

        if ('' === $subject) {
            $this->assertSame([], $lines, $case);

            return;
        }

        $printed = str_replace(' ', '', implode('', $lines));
        $expected = str_replace(' ', '', $subject);

        if ($printed === $expected) {
            return;
        }

        $this->assertStringEndsWith(self::ELLIPSIS, $printed, $case.': shortened message');
        $kept = substr($printed, 0, -\strlen(self::ELLIPSIS));
        if ('' !== $kept) {
            $this->assertStringStartsWith($kept, $expected, $case.': shortened message is a prefix');
        }
    }

    /**
     * @param callable(int): string $text
     */
    private function render(callable $text, int $length, bool $withPayer): MeasuringTCPDF
    {
        // name, postal code and town are required by the standard
        $address = Address::structured(
            $text($length) ?: 'X',
            $text($length) ?: null,
            $text(min($length, 16)) ?: null,
            $text(min($length, 16)) ?: '1',
            $text(min($length, 35)) ?: 'X',
            'CH',
        );

        $pdf = new MeasuringTCPDF();
        $pdf->addPage();

        PDFHelper::addEsrPayment(
            $pdf,
            $this->payment($text(2 * $length)),
            $address,
            $withPayer ? $address : Address::structured('', null, null, null, null, 'CH'),
        );

        return $pdf;
    }

    private function payment(string $subject): EsrPayment
    {
        return new EsrPayment(
            mode: AddressType::STRUCTURED,
            qrIban: 'CH4431999123000889012',
            iban: 'CH5800791123000889012',
            amount: 199700,
            reference: '210000000003139471430009017',
            subject: $subject,
        );
    }

    /**
     * @return array<string, array{0: float, 1: float, 2: float}>
     */
    private function columns(): array
    {
        return [
            'receipt' => [EsrLayout::OUTER_BORDER, EsrLayout::TOP + EsrLayout::MARGIN + EsrLayout::TITLE_HEIGHT, EsrLayout::RECEIPT_INFO_HEIGHT],
            'payment part' => [EsrLayout::PAYMENT_INFO_X, EsrLayout::TOP + EsrLayout::MARGIN, EsrLayout::PAYMENT_INFO_HEIGHT],
        ];
    }

    /**
     * The information-block lines of a column; the receipt's column continues with the
     * amount section, which is cut off.
     *
     * @return list<array{text: string, x: float, y: float, width: float, measured: float, size: float, bold: bool}>
     */
    private function infoLines(MeasuringTCPDF $pdf, float $x): array
    {
        $lines = [];

        foreach ($pdf->linesAt($x) as $line) {
            if ('Währung' === $line['text'] || 'Empfangsschein' === $line['text']) {
                if ([] !== $lines) {
                    break;
                }

                continue;
            }

            $lines[] = $line;
        }

        return $lines;
    }

    /**
     * @return list<string>
     */
    private function messageLines(MeasuringTCPDF $pdf): array
    {
        $lines = [];
        $inside = false;

        foreach ($this->infoLines($pdf, EsrLayout::PAYMENT_INFO_X) as $line) {
            if ($line['bold']) {
                $inside = 'Zusätzliche Informationen' === $line['text'];

                continue;
            }

            if ($inside) {
                $lines[] = $line['text'];
            }
        }

        return $lines;
    }
}
