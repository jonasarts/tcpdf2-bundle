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

namespace jonasarts\Bundle\TCPDFBundle\TCPDF\Esr;

use jonasarts\Bundle\TCPDFBundle\TCPDF\TCPDF;

/**
 * Draws a Swiss QR-bill into the bottom 105 mm of the current page.
 *
 * This is the rendering core. Everything it needs has already been decided by the time it
 * is called: the values are normalised ({@see EsrBill}), the payload is built
 * ({@see QrPayload}), the information blocks are assembled ({@see EsrInfoBlocks}) and the asset
 * paths are resolved. What is left here is placement, which is why the class reads as a
 * sequence of coordinates.
 *
 * No page break is performed - the caller decides whether the bill goes onto the current
 * page or a fresh one.
 */
abstract class EsrBillRenderer
{
    /**
     * @param string $scissorsAsset absolute path of the scissors glyph
     * @param string $crossAsset    absolute path of the Swiss cross
     */
    public static function render(TCPDF $pdf, EsrBill $bill, string $scissorsAsset, string $crossAsset): void
    {
        $outerBorder = $pdf->getEsrOuterBorder();

        self::drawSeparators($pdf, $scissorsAsset, $outerBorder);
        self::drawReceipt($pdf, $bill, $outerBorder);
        self::drawPaymentPart($pdf, $bill, $crossAsset, $outerBorder);
    }

    /**
     * The tear-off fold line, the split between the two parts, and the scissors glyph.
     */
    private static function drawSeparators(TCPDF $pdf, string $scissorsAsset, float $outerBorder): void
    {
        $y = EsrLayout::TOP;

        $pdf->drawLine(0, $y, EsrLayout::A4_WIDTH, $y);
        $pdf->drawLine(EsrLayout::RECEIPT_WIDTH, $y, EsrLayout::RECEIPT_WIDTH, EsrLayout::A4_HEIGHT);

        $pdf->drawImage($scissorsAsset, $outerBorder, $y - EsrLayout::SCISSORS_SIZE, EsrLayout::SCISSORS_SIZE);
    }

    /**
     * Empfangsschein - the left part the payer keeps.
     */
    private static function drawReceipt(TCPDF $pdf, EsrBill $bill, float $outerBorder): void
    {
        $x = $outerBorder;
        $contentWidth = EsrLayout::receiptContentWidth($outerBorder);
        $y = EsrLayout::TOP;

        // - Titel
        $y += EsrLayout::MARGIN;
        $pdf->setFont('helvetica', 'B', EsrLayout::FONT_SIZE_TITLE);
        $pdf->drawText('Empfangsschein', $x, $y, $contentWidth, EsrLayout::LABEL_HEIGHT);
        $pdf->setFont('helvetica', '', EsrLayout::FONT_SIZE_RECEIPT);

        // - Angaben
        $y += EsrLayout::TITLE_HEIGHT;
        $blockHeight = self::drawInfoBlocks(
            $pdf,
            EsrInfoBlocks::receipt($bill),
            $x,
            $y,
            $contentWidth,
            EsrLayout::FONT_SIZE_RECEIPT_HEADING,
            EsrLayout::FONT_SIZE_RECEIPT,
        );

        // No payer -> fill-in box below the blocks just drawn. Its 52 mm span the receipt
        // between its prescribed 5 mm margins, so it is anchored there rather than at the
        // text border, which the caller may have widened for their printer.
        if (!$bill->sender->hasName()) {
            $pdf->drawCornerRect(EsrLayout::MARGIN, $y + $blockHeight + self::fieldAdvance(EsrLayout::FONT_SIZE_RECEIPT), EsrLayout::RECEIPT_PAYER_BOX_WIDTH, EsrLayout::RECEIPT_PAYER_BOX_HEIGHT);
        }

        // - Betrag
        $y += EsrLayout::RECEIPT_INFO_HEIGHT;
        $pdf->setFont('helvetica', 'B', EsrLayout::FONT_SIZE_RECEIPT_LABEL);
        $pdf->drawText('Währung', $x, $y, EsrLayout::CURRENCY_COLUMN_WIDTH, EsrLayout::LABEL_HEIGHT);
        $pdf->drawText(
            'Betrag',
            $bill->hasAmount() ? EsrLayout::RECEIPT_AMOUNT_X : EsrLayout::RECEIPT_EMPTY_AMOUNT_LABEL_X,
            $y,
            EsrLayout::AMOUNT_COLUMN_WIDTH,
            EsrLayout::LABEL_HEIGHT,
        );
        $pdf->setFont('helvetica', '', EsrLayout::FONT_SIZE_RECEIPT);
        $pdf->drawText('CHF', $x, $y + self::amountAdvance(EsrLayout::FONT_SIZE_RECEIPT), EsrLayout::CURRENCY_COLUMN_WIDTH, EsrLayout::LABEL_HEIGHT);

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
     */
    private static function drawPaymentPart(TCPDF $pdf, EsrBill $bill, string $crossAsset, float $outerBorder): void
    {
        $infoWidth = EsrLayout::paymentInfoWidth($outerBorder);
        $x = EsrLayout::RECEIPT_WIDTH + EsrLayout::MARGIN;
        $y = EsrLayout::TOP;

        // - Titel
        $y += EsrLayout::MARGIN;
        $pdf->setFont('helvetica', 'B', EsrLayout::FONT_SIZE_TITLE);
        $pdf->drawText('Zahlteil', $x, $y, EsrLayout::PAYMENT_WIDTH, EsrLayout::LABEL_HEIGHT);
        $pdf->setFont('helvetica', '', EsrLayout::FONT_SIZE_PAYMENT);

        // - QR Code; quality -> L M Q H : low medium quartile high error correction
        $y += EsrLayout::TITLE_HEIGHT + EsrLayout::MARGIN;
        $pdf->drawQrCode($bill->qrPayload(), $x, $y, EsrLayout::QR_SIZE, 'M');

        // SWISS QR - centred on the code
        $crossOffset = (EsrLayout::QR_SIZE - EsrLayout::CROSS_SIZE) / 2;
        $pdf->drawImage($crossAsset, $x + $crossOffset, $y + $crossOffset, EsrLayout::CROSS_SIZE, EsrLayout::CROSS_SIZE);

        // - Betrag
        $y += EsrLayout::QR_SIZE + EsrLayout::MARGIN;
        $pdf->setFont('helvetica', 'B', EsrLayout::FONT_SIZE_PAYMENT_LABEL);
        $pdf->drawText('Währung', $x, $y, EsrLayout::CURRENCY_COLUMN_WIDTH, EsrLayout::LABEL_HEIGHT);
        $pdf->drawText(
            'Betrag',
            $bill->hasAmount() ? EsrLayout::PAYMENT_AMOUNT_X : EsrLayout::PAYMENT_EMPTY_AMOUNT_LABEL_X,
            $y,
            EsrLayout::AMOUNT_COLUMN_WIDTH,
            EsrLayout::LABEL_HEIGHT,
        );
        $pdf->setFont('helvetica', '', EsrLayout::FONT_SIZE_PAYMENT);
        $pdf->drawText('CHF', $x, $y + self::amountAdvance(EsrLayout::FONT_SIZE_PAYMENT), EsrLayout::CURRENCY_COLUMN_WIDTH, EsrLayout::LABEL_HEIGHT);

        if ($bill->hasAmount()) {
            $pdf->drawText($bill->amountPrinted, EsrLayout::PAYMENT_AMOUNT_X, $y + self::amountAdvance(EsrLayout::FONT_SIZE_PAYMENT), EsrLayout::AMOUNT_COLUMN_WIDTH, EsrLayout::LABEL_HEIGHT);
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
        $y = EsrLayout::TOP + EsrLayout::MARGIN;
        $blockHeight = self::drawInfoBlocks(
            $pdf,
            EsrInfoBlocks::payment($bill),
            EsrLayout::PAYMENT_INFO_X,
            $y,
            $infoWidth,
            EsrLayout::FONT_SIZE_PAYMENT_HEADING,
            EsrLayout::FONT_SIZE_PAYMENT,
        );

        // no payer -> fill-in box, placed below the blocks just drawn
        if (!$bill->sender->hasName()) {
            $pdf->drawCornerRect(EsrLayout::PAYMENT_INFO_X, $y + $blockHeight + self::fieldAdvance(EsrLayout::FONT_SIZE_PAYMENT), EsrLayout::PAYMENT_PAYER_BOX_WIDTH, EsrLayout::PAYMENT_PAYER_BOX_HEIGHT);
        }
    }

    /**
     * Place the information blocks line by line and report the height they consumed.
     *
     * Drawn rather than handed to the HTML renderer: that is what allows the heading to be
     * bold, as chapter 3.4 requires, and the advances to be exactly what the Style Guide's
     * reference layout uses. Lines too wide for the column are broken here, so the height
     * accounts for them.
     *
     * @param list<EsrInfoBlock> $blocks
     */
    private static function drawInfoBlocks(
        TCPDF $pdf,
        array $blocks,
        float $x,
        float $top,
        float $width,
        float $headingSize,
        float $valueSize,
    ): float {
        $y = $top;

        foreach ($blocks as $index => $block) {
            if ($index > 0) {
                $y += EsrLayout::BLOCK_GAP_RATIO * $valueSize * EsrLayout::PT_TO_MM;
            }

            $pdf->setFont('helvetica', 'B', $headingSize);
            foreach (self::wrap($pdf, $block->heading, $width) as $line) {
                $pdf->drawText($line, $x, $y, $width, EsrLayout::LABEL_HEIGHT);
                $y += self::headingAdvance($valueSize);
            }

            $pdf->setFont('helvetica', '', $valueSize);
            foreach ($block->lines as $text) {
                foreach (self::wrap($pdf, $text, $width) as $line) {
                    $pdf->drawText($line, $x, $y, $width, EsrLayout::LABEL_HEIGHT);
                    $y += EsrLayout::LINE_ADVANCE_RATIO * $valueSize * EsrLayout::PT_TO_MM;
                }
            }
        }

        return $y - $top;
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
        return EsrLayout::LINE_ADVANCE_RATIO * $valueSize * EsrLayout::PT_TO_MM;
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
