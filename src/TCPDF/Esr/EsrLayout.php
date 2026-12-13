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

/**
 * The fixed millimetre geometry and type sizes of the Swiss QR-bill.
 *
 * These are not tuning knobs: the payment part, the receipt, the QR code and the
 * corner-marked fill-in fields are prescribed by the QR-bill implementation guidelines,
 * and a bank may reject a bill that deviates. The values are collected here so the
 * rendering code reads as layout rather than as arithmetic.
 *
 * The bill occupies the bottom 105 mm of the page: a 62 mm receipt on the left, a 148 mm
 * payment part on the right. The y coordinates here are those on A4 portrait; the
 * renderer moves the bill with the bottom edge of the page it draws on.
 */
abstract class EsrLayout
{
    // region page and parts

    public const A4_WIDTH = 210.0;

    public const A4_HEIGHT = 297.0;

    /**
     * Height of the whole bill, measured up from the bottom edge of the page.
     */
    public const PART_HEIGHT = 105.0;

    public const RECEIPT_WIDTH = 62.0;

    public const PAYMENT_WIDTH = self::A4_WIDTH - self::RECEIPT_WIDTH;

    /**
     * Y of the horizontal fold line - where the bill starts - on A4 portrait. On another
     * page it is the page height less {@see PART_HEIGHT}.
     */
    public const TOP = self::A4_HEIGHT - self::PART_HEIGHT;

    /**
     * Inner margin of both parts.
     */
    public const MARGIN = 5.0;

    /**
     * Outer print border: how far the text is inset from the page edges.
     *
     * The Style Guide's dimensioned drawing ("Präzise Masse", page 6) gives the receipt as
     * 5 | 52 | 5 and the payment part's information column as 87 with a 5 mm margin, in
     * red and therefore mandatory - so 5 mm is the default.
     *
     * It is adjustable through {@see TCPDF::setEsrOuterBorder()} because printers differ:
     * where the non-printable edge is wider than 5 mm, the receipt comes out cut off, and
     * a larger border is the lesser evil. The prescribed fill-in fields stay at the 5 mm
     * margin either way, since their sizes are fixed.
     */
    public const OUTER_BORDER = 5.0;

    /**
     * Range accepted for the outer border. Below 5 mm the layout would undercut the
     * margin the standard prescribes.
     */
    public const OUTER_BORDER_MIN = 5.0;

    /**
     * Above 7 mm the receipt's texts collide.
     *
     * The border moves the receipt's text column, but the "Betrag" label of a bill without
     * an amount stays where the Style Guide puts it, at {@see RECEIPT_EMPTY_AMOUNT_LABEL_X}.
     * "Währung" (6 pt bold, 9.17 mm) runs into it from 8.13 mm; 7 mm keeps a millimetre
     * between them, and still covers the common quarter-inch (6.35 mm) non-printable edge.
     */
    public const OUTER_BORDER_MAX = 7.0;

    // endregion

    // region content columns

    /**
     * Usable width of the receipt column at the default border: 52 mm, as prescribed.
     */
    public const RECEIPT_CONTENT_WIDTH = self::RECEIPT_WIDTH - self::MARGIN - self::OUTER_BORDER;

    /**
     * Usable width of the receipt column for a given outer border.
     */
    public static function receiptContentWidth(float $outerBorder): float
    {
        return self::RECEIPT_WIDTH - self::MARGIN - $outerBorder;
    }

    /**
     * Usable width of the payment part's information column for a given outer border.
     */
    public static function paymentInfoWidth(float $outerBorder): float
    {
        return self::A4_WIDTH - self::PAYMENT_INFO_X - $outerBorder;
    }

    /**
     * Height reserved for the receipt's information block. Mirrors the vertical rhythm of
     * the payment part (QR code plus the margin above and below it) - the receipt has no
     * QR code of its own, so this is stated as its own value.
     */
    public const RECEIPT_INFO_HEIGHT = 56.0;

    /**
     * X of the information column in the payment part - right of the QR code.
     */
    public const PAYMENT_INFO_X = self::RECEIPT_WIDTH + self::MARGIN + self::QR_SIZE + self::MARGIN;

    public const PAYMENT_INFO_WIDTH = self::A4_WIDTH - self::PAYMENT_INFO_X - self::OUTER_BORDER;

    /**
     * Height available for the payment part's information column.
     *
     * The column sits beside the title rather than below it, so it starts at the top
     * margin and runs to the amount section: 105 - 5 margin - 22 amount - 10 further
     * information - 5 margin = 63 mm. The Style Guide's worked examples bear that out -
     * their information columns start 5 mm below the fold and the fullest of them reaches
     * 67 mm, just short of the amount section at 68 mm.
     *
     * The receipt is different: its column does start below the title area, which is why
     * {@see RECEIPT_INFO_HEIGHT} is 56 mm rather than 63.
     */
    public const PAYMENT_INFO_HEIGHT = self::PART_HEIGHT
        - 2 * self::MARGIN
        - self::PAYMENT_AMOUNT_ROW_HEIGHT
        - self::FURTHER_INFO_HEIGHT;

    /**
     * Heights of the amount section, which the two parts do not share: the Style Guide's
     * dimensioned drawing ("Präzise Masse", page 6) gives the receipt 14 mm and the
     * payment part 22 mm.
     */
    public const RECEIPT_AMOUNT_ROW_HEIGHT = 14.0;

    public const PAYMENT_AMOUNT_ROW_HEIGHT = 22.0;

    /**
     * The payment part's "Weitere Informationen" area below the amount section. Nothing is
     * written into it yet; it is reserved so the column above it ends where it should.
     */
    public const FURTHER_INFO_HEIGHT = 10.0;

    // endregion

    // region QR code

    public const QR_SIZE = 46.0;

    /**
     * The Swiss cross, centred on the QR code.
     */
    public const CROSS_SIZE = 7.0;

    /**
     * Width of the scissors glyph, which sits directly above the fold line.
     */
    public const SCISSORS_SIZE = 5.0;

    // endregion

    // region rows

    /**
     * Height of a single label or value row.
     */
    public const LABEL_HEIGHT = 4.0;

    /**
     * Points to millimetres, for turning the type sizes below into vertical advances.
     */
    public const PT_TO_MM = 25.4 / 72;

    /**
     * Vertical advances, as multiples of the type size of the values they belong to.
     *
     * Measured off the QR-bill Style Guide's reference layout (page 9), which is drawn 1:1
     * and sets its values at 10 pt: a heading line advances 9.10 pt to its first value, a
     * value line advances 11.00 pt to the next, and a block boundary puts 23.90 pt between
     * the last value and the next heading. A heading and its values are consecutive lines
     * - the air belongs between blocks, not inside them.
     *
     * Expressed as ratios so the receipt, set two points smaller, follows automatically.
     *
     * The ratios are calibrated on the rendered result, not taken from those figures
     * directly: where the type size changes from one line to the next, the engine places
     * the glyphs a little lower within the line, which shifts a heading against its values
     * by about a fifth of the type size. `EsrRenderingTest` asserts the rendered distances
     * against the reference, so a change here is caught by its numbers rather than by
     * these.
     */
    public const HEADING_ADVANCE_RATIO = 0.89;

    public const LINE_ADVANCE_RATIO = 1.10;

    public const BLOCK_GAP_RATIO = 1.31;

    /**
     * Step from a "Zahlbar durch" heading to the fill-in field below it.
     *
     * Wider than the step to a value line: page 23 of the Style Guide sets the field
     * 3.56 mm below the receipt's heading and 4.49 mm below the payment part's, which is
     * 0.66 of the type size more than a heading advance in both parts.
     */
    public const FIELD_ADVANCE_RATIO = 1.55;

    /**
     * Height of the title area, and therefore the step from the title to what follows.
     *
     * The dimensioned drawing gives both parts 5 mm of margin and then 7 mm of title, so
     * the receipt's information column starts 12 mm below the fold and the payment part's
     * QR code 17 mm below it.
     */
    public const TITLE_HEIGHT = 7.0;

    /**
     * Width of the "CHF" currency column.
     *
     * Not the width the currency texts are drawn into: the bold "Währung" label is wider
     * than this from 7 pt up, so the renderer gives both texts the whole span up to the
     * amount column.
     */
    public const CURRENCY_COLUMN_WIDTH = 10.0;

    /**
     * Width of the printed amount column.
     */
    public const AMOUNT_COLUMN_WIDTH = 30.0;

    /**
     * Distance from a part's left margin to its amount column.
     *
     * Measured off the Style Guide's full mock-up (page 12, drawn 1:1), where the "Betrag"
     * label and the amount below it start at 27 mm in the receipt and 89 mm in the payment
     * part - 22 mm past each part's 5 mm margin. Independent of the outer print border:
     * the amount column is fixed relative to the part, not to the text.
     */
    public const AMOUNT_COLUMN_OFFSET = 22.0;

    /**
     * X of the amount column in the receipt: 27 mm.
     */
    public const RECEIPT_AMOUNT_X = self::MARGIN + self::AMOUNT_COLUMN_OFFSET;

    /**
     * X of the amount column in the payment part: 89 mm.
     */
    public const PAYMENT_AMOUNT_X = self::RECEIPT_WIDTH + self::MARGIN + self::AMOUNT_COLUMN_OFFSET;

    /**
     * X of the "Betrag" label when no amount is printed.
     *
     * The label then sits next to "Währung" instead of over the amount column, because
     * there is no amount to head - only the corner-marked field, which starts further
     * left than the column does. Measured off the Style Guide's worked examples, which
     * are drawn 1:1: the amountless bill on page 23 and the empty-field page 7 both put
     * it here, while every example that does print an amount puts the label at
     * {@see RECEIPT_AMOUNT_X} / {@see PAYMENT_AMOUNT_X}.
     */
    public const RECEIPT_EMPTY_AMOUNT_LABEL_X = 17.3;

    public const PAYMENT_EMPTY_AMOUNT_LABEL_X = 81.7;

    /**
     * Vertical offset of the corner-marked amount field from the amount label row.
     *
     * The two parts differ, which the Style Guide's amountless bill (page 23, drawn 1:1)
     * shows and page 7 repeats: the receipt's 30 x 10 mm field starts level with the
     * "Währung / Betrag" line, while the payment part's larger 40 x 15 mm field starts a
     * line lower, beside "CHF". Measured there as 0.62 mm and 4.43 mm below the label's
     * cap height; the values below place the field there once the engine's own text offset
     * is accounted for, and `EsrRenderingTest` asserts the rendered distances.
     */
    public const RECEIPT_AMOUNT_BOX_OFFSET_Y = 1.31;

    public const PAYMENT_AMOUNT_BOX_OFFSET_Y = 5.3;

    /**
     * Height of the receipt's "Annahmestelle" area, the last 18 mm above its margin.
     */
    public const ACCEPTANCE_POINT_HEIGHT = 18.0;

    // endregion

    // region corner-marked fill-in fields

    public const RECEIPT_AMOUNT_BOX_WIDTH = 30;

    public const RECEIPT_AMOUNT_BOX_HEIGHT = 10;

    public const RECEIPT_PAYER_BOX_WIDTH = 52;

    public const RECEIPT_PAYER_BOX_HEIGHT = 20;

    public const PAYMENT_AMOUNT_BOX_WIDTH = 40;

    public const PAYMENT_AMOUNT_BOX_HEIGHT = 15;

    public const PAYMENT_PAYER_BOX_WIDTH = 65;

    public const PAYMENT_PAYER_BOX_HEIGHT = 25;

    // endregion

    // region type sizes

    /**
     * The titles "Empfangsschein" and "Zahlteil" - the one exception both parts share.
     */
    public const FONT_SIZE_TITLE = 11.0;

    /**
     * Body text of the payment part.
     *
     * Chapter 3.4 allows 6 to 10 pt here and recommends 10 pt, with headings 2 pt smaller,
     * noting that 10/8 pt also scans best. That recommendation is what this bundle uses.
     *
     * It was not always reachable: while the information blocks were set as HTML, a fully
     * populated bill measured 77.71 mm at 10/8 against the {@see PAYMENT_INFO_HEIGHT} of
     * 76 mm, so the layout had to fall back to 9/7. Drawing the blocks line by line
     * removed the excess spacing that caused it.
     *
     * Both figures are asserted by `EsrRenderingTest`. The vertical advances follow from
     * this size through the ratios above, so changing it rescales the blocks.
     *
     * It is the size the payment part starts at: values too long for it make the renderer
     * step down to {@see FONT_SIZE_PAYMENT_MIN}, see {@see paymentFontSizes()}.
     */
    public const FONT_SIZE_PAYMENT = 10.0;

    /**
     * The smallest value size of the payment part.
     *
     * Chapter 3.4 sets the floor at 6 pt for headings and values alike, and wants headings
     * 2 pt below their values - so the values cannot go below 8 pt without their headings
     * going below 6.
     */
    public const FONT_SIZE_PAYMENT_MIN = 8.0;

    /**
     * How finely the payment part steps down from {@see FONT_SIZE_PAYMENT}.
     */
    public const FONT_SIZE_PAYMENT_STEP = 0.5;

    /**
     * Body text of the receipt.
     *
     * Chapter 3.4 states this one outright rather than as a range: 8 pt for the values and
     * 6 pt for the headings. Both are met exactly.
     */
    public const FONT_SIZE_RECEIPT = 8.0;

    /**
     * The bold "Währung / Betrag" labels, 2 pt below their values as chapter 3.4 requires.
     */
    public const FONT_SIZE_PAYMENT_LABEL = self::FONT_SIZE_PAYMENT - 2;

    public const FONT_SIZE_RECEIPT_LABEL = self::FONT_SIZE_RECEIPT - 2;

    /**
     * Headings inside the printed information blocks, likewise 2 pt below their values.
     *
     * Chapter 3.4 requires the "Amount" and "Details" headings to be the same size, so
     * these always equal the label sizes above - including when the payment part is set
     * smaller than {@see FONT_SIZE_PAYMENT}.
     */
    public const FONT_SIZE_PAYMENT_HEADING = self::FONT_SIZE_PAYMENT - 2;

    public const FONT_SIZE_RECEIPT_HEADING = self::FONT_SIZE_RECEIPT - 2;

    /**
     * The value sizes the payment part may be set in, largest first: from
     * {@see FONT_SIZE_PAYMENT} down to {@see FONT_SIZE_PAYMENT_MIN}.
     *
     * @return non-empty-list<float>
     */
    public static function paymentFontSizes(): array
    {
        $sizes = [];

        for ($size = self::FONT_SIZE_PAYMENT; $size >= self::FONT_SIZE_PAYMENT_MIN; $size -= self::FONT_SIZE_PAYMENT_STEP) {
            $sizes[] = $size;
        }

        return $sizes;
    }

    // endregion
}
