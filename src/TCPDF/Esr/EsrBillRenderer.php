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

namespace jonasarts\Bundle\TCPDFBundle\TCPDF\Esr;

use jonasarts\Bundle\TCPDFBundle\Exception\InvalidArgumentException;
use jonasarts\Bundle\TCPDFBundle\TCPDF\TCPDF;
use jonasarts\SwissQrBill\QrBill;

/**
 * Draws a Swiss QR-bill into the bottom 105 mm of the current page, left-aligned.
 *
 * The layout constants of {@see EsrLayout} describe the bill on A4 portrait; on any other
 * page the bill keeps its x coordinates and moves with the bottom edge of the page.
 *
 * This is the rendering core. Everything it needs has already been decided by the time it
 * is called: the values are normalised and the payload is built by {@see QrBill} of
 * `jonasarts/swiss-qr-bill`, which also supplies the print forms (IBAN and reference in
 * groups, the amount with its thousands separator, the currency); the information blocks
 * are assembled ({@see EsrInfoBlocks}) and the asset paths are resolved. What is left here
 * is placement, which is why the class reads as a sequence of coordinates.
 *
 * No page break is performed - the caller decides whether the bill goes onto the current
 * page or a fresh one.
 */
abstract class EsrBillRenderer
{
    /**
     * Marks shortened text, as chapter 3.5.4 of the Implementation Guidelines prescribes.
     */
    private const string ELLIPSIS = '...';

    /**
     * @param QrBill|EsrBill $bill          the bill; the deprecated {@see EsrBill} is drawn
     *                                      through the {@see QrBill} it wraps
     * @param string         $scissorsAsset absolute path of the scissors glyph
     * @param string         $crossAsset    absolute path of the Swiss cross
     *
     * @throws InvalidArgumentException if an asset is not an image; the entry points have
     *                                  checked both before they start a page
     */
    public static function render(TCPDF $pdf, QrBill|EsrBill $bill, string $scissorsAsset, string $crossAsset): void
    {
        if ($bill instanceof EsrBill) {
            $bill = $bill->toQrBill();
        }

        $outerBorder = $pdf->getEsrOuterBorder();
        $top = self::top($pdf);

        // Lines are measured on a document of their own while the layout is decided, so
        // trying a size leaves no font switch behind in the bill's content stream.
        $probe = new TCPDF();

        self::drawSeparators($pdf, $top, $scissorsAsset, $outerBorder);
        self::drawReceipt($pdf, $probe, $top, $bill, $outerBorder);
        self::drawPaymentPart($pdf, $probe, $top, $bill, $crossAsset, $outerBorder);
    }

    /**
     * Y of the fold line on the current page: the bill ends at the bottom edge.
     *
     * A page narrower than the bill cuts it off. Drawing it there is deprecated, not
     * rejected, because 8.6 drew it; it throws in 9.0.
     */
    private static function top(TCPDF $pdf): float
    {
        // the engine keeps the page size in points, so 297 mm come back as 297.00008
        $width = round($pdf->getPageWidth(), 2);
        $height = round($pdf->getPageHeight(), 2);

        if ($width < EsrLayout::A4_WIDTH) {
            // silenced, as Symfony does: it reaches the deprecation log, not the output
            @trigger_error(sprintf('Since jonasarts/tcpdf2-bundle 8.7: a QR-bill drawn on a page %s mm wide is cut off, it needs %s mm; this will throw a %s in 9.0.', $width, EsrLayout::A4_WIDTH, InvalidArgumentException::class), \E_USER_DEPRECATED);
        }

        return $height - EsrLayout::PART_HEIGHT;
    }

    /**
     * The tear-off fold line, the split between the two parts, and the scissors glyph.
     *
     * @throws InvalidArgumentException if the scissors asset is not an image
     */
    private static function drawSeparators(TCPDF $pdf, float $top, string $scissorsAsset, float $outerBorder): void
    {
        $y = $top;

        $pdf->drawLine(0, $y, EsrLayout::A4_WIDTH, $y);
        $pdf->drawLine(EsrLayout::RECEIPT_WIDTH, $y, EsrLayout::RECEIPT_WIDTH, $y + EsrLayout::PART_HEIGHT);

        $pdf->drawImage($scissorsAsset, $outerBorder, $y - EsrLayout::SCISSORS_SIZE, EsrLayout::SCISSORS_SIZE);
    }

    /**
     * Empfangsschein - the left part the payer keeps.
     */
    private static function drawReceipt(TCPDF $pdf, TCPDF $probe, float $top, QrBill $bill, float $outerBorder): void
    {
        $x = $outerBorder;
        $contentWidth = EsrLayout::receiptContentWidth($outerBorder);
        $y = $top;

        // chapter 3.4 fixes the receipt's sizes, so too long values can only be shortened
        [, $plan] = self::fitInfoBlocks($probe, EsrInfoBlocks::receipt($bill), $contentWidth, EsrLayout::RECEIPT_INFO_HEIGHT, [EsrLayout::FONT_SIZE_RECEIPT]);

        // - Titel
        $y += EsrLayout::MARGIN;
        $pdf->setFont('helvetica', 'B', EsrLayout::FONT_SIZE_TITLE);
        $pdf->drawText('Empfangsschein', $x, $y, $contentWidth, EsrLayout::LABEL_HEIGHT);
        $pdf->setFont('helvetica', '', EsrLayout::FONT_SIZE_RECEIPT);

        // - Angaben
        $y += EsrLayout::TITLE_HEIGHT;
        $blockHeight = self::drawInfoBlocks($pdf, $plan, $x, $y, $contentWidth, EsrLayout::FONT_SIZE_RECEIPT);

        // No payer -> fill-in box below the blocks just drawn. Its 52 mm span the receipt
        // between its prescribed 5 mm margins, so it is anchored there rather than at the
        // text border, which the caller may have widened for their printer.
        if (!$bill->sender->hasName()) {
            $pdf->drawCornerRect(EsrLayout::MARGIN, $y + $blockHeight + self::fieldAdvance(EsrLayout::FONT_SIZE_RECEIPT), EsrLayout::RECEIPT_PAYER_BOX_WIDTH, EsrLayout::RECEIPT_PAYER_BOX_HEIGHT);
        }

        // - Betrag
        $y += EsrLayout::RECEIPT_INFO_HEIGHT;
        $pdf->setFont('helvetica', 'B', EsrLayout::FONT_SIZE_RECEIPT_LABEL);
        // the currency column spans up to the amount column: the bold label is wider than
        // the 10 mm the currency value needs, and the engine breaks a word that overflows its box
        $currencyWidth = EsrLayout::RECEIPT_AMOUNT_X - $x;
        $pdf->drawText('Währung', $x, $y, $currencyWidth, EsrLayout::LABEL_HEIGHT);
        $pdf->drawText(
            'Betrag',
            $bill->hasAmount() ? EsrLayout::RECEIPT_AMOUNT_X : EsrLayout::RECEIPT_EMPTY_AMOUNT_LABEL_X,
            $y,
            EsrLayout::AMOUNT_COLUMN_WIDTH,
            EsrLayout::LABEL_HEIGHT,
        );
        $pdf->setFont('helvetica', '', EsrLayout::FONT_SIZE_RECEIPT);
        $pdf->drawText($bill->currency, $x, $y + self::amountAdvance(EsrLayout::FONT_SIZE_RECEIPT), $currencyWidth, EsrLayout::LABEL_HEIGHT);

        if ($bill->hasAmount()) {
            $pdf->drawText($bill->amountPrinted, EsrLayout::RECEIPT_AMOUNT_X, $y + self::amountAdvance(EsrLayout::FONT_SIZE_RECEIPT), EsrLayout::AMOUNT_COLUMN_WIDTH, EsrLayout::LABEL_HEIGHT);

            return;
        }

        // 30 x 10 mm, starting level with the label row
        $pdf->drawCornerRect(
            EsrLayout::RECEIPT_AMOUNT_X,
            $y + EsrLayout::RECEIPT_AMOUNT_BOX_OFFSET_Y,
            EsrLayout::RECEIPT_AMOUNT_BOX_WIDTH,
            EsrLayout::RECEIPT_AMOUNT_BOX_HEIGHT,
        );

        // - Annahmestelle, below the amount section
        $y += EsrLayout::RECEIPT_AMOUNT_ROW_HEIGHT;
        $pdf->setFont('helvetica', 'B', EsrLayout::FONT_SIZE_RECEIPT_LABEL);
        $pdf->drawText('Annahmestelle  ', $x, $y, $contentWidth, EsrLayout::ACCEPTANCE_POINT_HEIGHT, 'R');
    }

    /**
     * Zahlteil - the right part, carrying the QR code.
     *
     * @throws InvalidArgumentException if the cross asset is not an image
     */
    private static function drawPaymentPart(TCPDF $pdf, TCPDF $probe, float $top, QrBill $bill, string $crossAsset, float $outerBorder): void
    {
        $infoWidth = EsrLayout::paymentInfoWidth($outerBorder);
        $x = EsrLayout::RECEIPT_WIDTH + EsrLayout::MARGIN;
        $y = $top;

        // The size the information blocks fit at sets the whole part: chapter 3.4 wants the
        // "Amount" headings the same size as the "Details" ones.
        [$valueSize, $plan] = self::fitInfoBlocks($probe, EsrInfoBlocks::payment($bill), $infoWidth, EsrLayout::PAYMENT_INFO_HEIGHT, EsrLayout::paymentFontSizes());
        $labelSize = $valueSize - 2;

        // - Titel
        $y += EsrLayout::MARGIN;
        $pdf->setFont('helvetica', 'B', EsrLayout::FONT_SIZE_TITLE);
        $pdf->drawText('Zahlteil', $x, $y, EsrLayout::PAYMENT_WIDTH, EsrLayout::LABEL_HEIGHT);
        $pdf->setFont('helvetica', '', $valueSize);

        // - QR Code; quality -> L M Q H : low medium quartile high error correction
        $y += EsrLayout::TITLE_HEIGHT + EsrLayout::MARGIN;
        $pdf->drawQrCode($bill->qrPayload(), $x, $y, EsrLayout::QR_SIZE, 'M');

        // SWISS QR - centred on the code
        $crossOffset = (EsrLayout::QR_SIZE - EsrLayout::CROSS_SIZE) / 2;
        $pdf->drawImage($crossAsset, $x + $crossOffset, $y + $crossOffset, EsrLayout::CROSS_SIZE, EsrLayout::CROSS_SIZE);

        // - Betrag
        $y += EsrLayout::QR_SIZE + EsrLayout::MARGIN;
        $pdf->setFont('helvetica', 'B', $labelSize);
        $currencyWidth = EsrLayout::PAYMENT_AMOUNT_X - $x;
        $pdf->drawText('Währung', $x, $y, $currencyWidth, EsrLayout::LABEL_HEIGHT);
        $pdf->drawText(
            'Betrag',
            $bill->hasAmount() ? EsrLayout::PAYMENT_AMOUNT_X : EsrLayout::PAYMENT_EMPTY_AMOUNT_LABEL_X,
            $y,
            EsrLayout::AMOUNT_COLUMN_WIDTH,
            EsrLayout::LABEL_HEIGHT,
        );
        $pdf->setFont('helvetica', '', $valueSize);
        $pdf->drawText($bill->currency, $x, $y + self::amountAdvance($valueSize), $currencyWidth, EsrLayout::LABEL_HEIGHT);

        if ($bill->hasAmount()) {
            $pdf->drawText($bill->amountPrinted, EsrLayout::PAYMENT_AMOUNT_X, $y + self::amountAdvance($valueSize), EsrLayout::AMOUNT_COLUMN_WIDTH, EsrLayout::LABEL_HEIGHT);
        } else {
            // 40 x 15 mm, right-aligned on the QR column and starting beside "CHF"
            $pdf->drawCornerRect(
                EsrLayout::PAYMENT_INFO_X - EsrLayout::PAYMENT_AMOUNT_BOX_WIDTH,
                $y + EsrLayout::PAYMENT_AMOUNT_BOX_OFFSET_Y,
                EsrLayout::PAYMENT_AMOUNT_BOX_WIDTH,
                EsrLayout::PAYMENT_AMOUNT_BOX_HEIGHT,
            );
        }

        // - Angaben - the information column starts back at the top of the part
        $y = $top + EsrLayout::MARGIN;
        $blockHeight = self::drawInfoBlocks($pdf, $plan, EsrLayout::PAYMENT_INFO_X, $y, $infoWidth, $valueSize);

        // no payer -> fill-in box, placed below the blocks just drawn
        if (!$bill->sender->hasName()) {
            $pdf->drawCornerRect(EsrLayout::PAYMENT_INFO_X, $y + $blockHeight + self::fieldAdvance($valueSize), EsrLayout::PAYMENT_PAYER_BOX_WIDTH, EsrLayout::PAYMENT_PAYER_BOX_HEIGHT);
        }
    }

    /**
     * Decide the size and the lines of the information blocks so that they fit the height
     * reserved for them.
     *
     * The order follows the Implementation Guidelines: first the largest size that fits
     * (chapter 3.4). At the smallest size, the additional information gives up lines from
     * the end and is marked "..." (3.5.4); if that is not enough, the names are held to two
     * lines and every other value to one (3.5.4 / 3.6.2 allow the names to be truncated),
     * again marked "...". What still does not fit is drawn as it is - that takes values
     * longer than the standard permits.
     *
     * @param list<EsrInfoBlock>    $blocks
     * @param non-empty-list<float> $sizes  value sizes to try, largest first
     *
     * @return array{0: float, 1: list<array{heading: list<string>, lines: list<string>}>}
     */
    private static function fitInfoBlocks(TCPDF $probe, array $blocks, float $width, float $reserved, array $sizes): array
    {
        foreach ($sizes as $size) {
            [$plan] = self::planInfoBlocks($probe, $blocks, $width, $size, false, null);

            if (self::planHeight($plan, $size) <= $reserved) {
                return [$size, $plan];
            }
        }

        $size = $sizes[\count($sizes) - 1];

        foreach ([false, true] as $capped) {
            [$plan, $messageCount] = self::planInfoBlocks($probe, $blocks, $width, $size, $capped, null);

            if (self::planHeight($plan, $size) <= $reserved) {
                return [$size, $plan];
            }

            // the additional information gives up one line at a time, keeping at least one
            for ($messageLines = $messageCount - 1; $messageLines >= 1; --$messageLines) {
                [$plan] = self::planInfoBlocks($probe, $blocks, $width, $size, $capped, $messageLines);

                if (self::planHeight($plan, $size) <= $reserved) {
                    return [$size, $plan];
                }
            }
        }

        return [$size, $plan];
    }

    /**
     * Break the blocks into printed lines at one size.
     *
     * @param list<EsrInfoBlock> $blocks
     * @param bool               $capped       hold names to two lines and other values to one
     * @param positive-int|null  $messageLines lines left to the additional information, null for all it needs
     *
     * @return array{0: list<array{heading: list<string>, lines: list<string>}>, 1: int} the plan, and the lines the additional information takes in it
     */
    private static function planInfoBlocks(TCPDF $probe, array $blocks, float $width, float $size, bool $capped, ?int $messageLines): array
    {
        $plan = [];
        $messageCount = 0;

        foreach ($blocks as $block) {
            $probe->setFont('helvetica', 'B', $size - 2);
            $heading = self::wrap($probe, $block->heading, $width);

            $probe->setFont('helvetica', '', $size);
            $lines = [];

            foreach ($block->lines as $index => $text) {
                $wrapped = self::wrap($probe, $text, $width);

                if ($block->message) {
                    if (null !== $messageLines) {
                        $wrapped = self::shorten($probe, $wrapped, $messageLines, $width);
                    }

                    $messageCount += \count($wrapped);
                } elseif ($capped) {
                    $wrapped = self::shorten($probe, $wrapped, $index === $block->nameLine ? 2 : 1, $width);
                }

                $lines = [...$lines, ...$wrapped];
            }

            $plan[] = ['heading' => $heading, 'lines' => $lines];
        }

        return [$plan, $messageCount];
    }

    /**
     * The height a plan takes at a value size, down to the advance below its last line.
     *
     * @param list<array{heading: list<string>, lines: list<string>}> $plan
     */
    private static function planHeight(array $plan, float $valueSize): float
    {
        $height = 0.0;

        foreach ($plan as $index => $block) {
            if ($index > 0) {
                $height += self::blockGap($valueSize);
            }

            $height += \count($block['heading']) * self::headingAdvance($valueSize);
            $height += \count($block['lines']) * self::lineAdvance($valueSize);
        }

        return $height;
    }

    /**
     * Place the planned information blocks line by line and report the height they consumed.
     *
     * Drawn rather than handed to the HTML renderer: that is what allows the heading to be
     * bold, as chapter 3.4 requires, and the advances to be exactly what the Style Guide's
     * reference layout uses.
     *
     * @param list<array{heading: list<string>, lines: list<string>}> $plan
     */
    private static function drawInfoBlocks(TCPDF $pdf, array $plan, float $x, float $top, float $width, float $valueSize): float
    {
        $y = $top;

        foreach ($plan as $index => $block) {
            if ($index > 0) {
                $y += self::blockGap($valueSize);
            }

            $pdf->setFont('helvetica', 'B', $valueSize - 2);
            foreach ($block['heading'] as $line) {
                $pdf->drawText($line, $x, $y, $width, EsrLayout::LABEL_HEIGHT);
                $y += self::headingAdvance($valueSize);
            }

            $pdf->setFont('helvetica', '', $valueSize);
            foreach ($block['lines'] as $line) {
                $pdf->drawText($line, $x, $y, $width, EsrLayout::LABEL_HEIGHT);
                $y += self::lineAdvance($valueSize);
            }
        }

        return $y - $top;
    }

    /**
     * Keep at most $max of the broken lines; if any are dropped, the last one kept ends in
     * "..." and still fits the column.
     *
     * @param list<string> $lines
     * @param positive-int $max
     *
     * @return list<string>
     */
    private static function shorten(TCPDF $probe, array $lines, int $max, float $width): array
    {
        if (\count($lines) <= $max) {
            return $lines;
        }

        $last = rtrim($lines[$max - 1]);

        while ('' !== $last && $probe->measureTextWidth($last.self::ELLIPSIS) > $width) {
            $last = rtrim(mb_substr($last, 0, -1));
        }

        return [...\array_slice($lines, 0, $max - 1), $last.self::ELLIPSIS];
    }

    /**
     * Step from the last value of a block to the next heading.
     */
    private static function blockGap(float $valueSize): float
    {
        return EsrLayout::BLOCK_GAP_RATIO * $valueSize * EsrLayout::PT_TO_MM;
    }

    /**
     * Step from one value line to the next.
     */
    private static function lineAdvance(float $valueSize): float
    {
        return EsrLayout::LINE_ADVANCE_RATIO * $valueSize * EsrLayout::PT_TO_MM;
    }

    /**
     * Step from a block heading to the value below it.
     */
    private static function headingAdvance(float $valueSize): float
    {
        return EsrLayout::HEADING_ADVANCE_RATIO * $valueSize * EsrLayout::PT_TO_MM;
    }

    /**
     * Step from the "Währung" and "Betrag" labels to the values below them.
     *
     * A full line, unlike {@see headingAdvance()}: the amount row is a label above its
     * value, where an information block sets its heading tight to the lines it governs.
     */
    private static function amountAdvance(float $valueSize): float
    {
        return self::lineAdvance($valueSize);
    }

    /**
     * Step from the end of a heading-only block to the fill-in field it announces.
     *
     * The blocks are only followed by a field when the payer is unknown, and that last
     * block then carries no values, so the cursor {@see drawInfoBlocks()} returns sits one
     * heading advance below the heading - the rest of the field advance remains.
     */
    private static function fieldAdvance(float $valueSize): float
    {
        return (EsrLayout::FIELD_ADVANCE_RATIO - EsrLayout::HEADING_ADVANCE_RATIO)
            * $valueSize * EsrLayout::PT_TO_MM;
    }

    /**
     * Break a line to the column width, in the currently selected font.
     *
     * Words first; a single word wider than the column is split at the character level so
     * nothing spills into the neighbouring column.
     *
     * @return list<string>
     */
    private static function wrap(TCPDF $pdf, string $text, float $width): array
    {
        if ('' === $text || $pdf->measureTextWidth($text) <= $width) {
            return [$text];
        }

        $lines = [];
        $current = '';

        foreach (explode(' ', $text) as $word) {
            $candidate = '' === $current ? $word : $current.' '.$word;

            if ($pdf->measureTextWidth($candidate) <= $width) {
                $current = $candidate;

                continue;
            }

            if ('' !== $current) {
                $lines[] = $current;
                $current = '';
            }

            $chunks = self::splitWord($pdf, $word, $width);
            $current = array_pop($chunks) ?? '';
            $lines = [...$lines, ...$chunks];
        }

        if ('' !== $current) {
            $lines[] = $current;
        }

        return $lines;
    }

    /**
     * @return list<string>
     */
    private static function splitWord(TCPDF $pdf, string $word, float $width): array
    {
        if ($pdf->measureTextWidth($word) <= $width) {
            return [$word];
        }

        $chunks = [];
        $current = '';

        foreach (mb_str_split($word) as $char) {
            if ('' !== $current && $pdf->measureTextWidth($current.$char) > $width) {
                $chunks[] = $current;
                $current = '';
            }

            $current .= $char;
        }

        if ('' !== $current) {
            $chunks[] = $current;
        }

        return $chunks;
    }
}
