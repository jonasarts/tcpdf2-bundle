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

/**
 * The fixed millimetre geometry and type sizes of the Swiss QR-bill.
 *
 * These are not tuning knobs: the payment part, the receipt, the QR code and the
 * corner-marked fill-in fields are prescribed by the QR-bill implementation guidelines,
 * and a bank may reject a bill that deviates. The values are collected here so the
 * rendering code reads as layout rather than as arithmetic.
 *
 * The bill occupies the bottom 105 mm of an A4 page: a 62 mm receipt on the left, a
 * 148 mm payment part on the right.
 */
abstract class EsrLayout
{
    // region page and parts

    public const float A4_WIDTH = 210.0;

    public const float A4_HEIGHT = 297.0;

    /**
     * Height of the whole bill, measured up from the bottom edge of the page.
     */
    public const float PART_HEIGHT = 105.0;

    public const float RECEIPT_WIDTH = 62.0;

    public const float PAYMENT_WIDTH = self::A4_WIDTH - self::RECEIPT_WIDTH;

    /**
     * Y of the horizontal fold line - where the bill starts.
     */
    public const float TOP = self::A4_HEIGHT - self::PART_HEIGHT;

    /**
     * Inner margin of both parts.
     */
    public const float MARGIN = 5.0;

    /**
     * Left and right print border of the page (margin plus 2 mm).
     */
    public const float OUTER_BORDER = 7.0;

    // endregion

    // region content columns

    /**
     * Usable width of the receipt column.
     */
    public const float RECEIPT_CONTENT_WIDTH = self::RECEIPT_WIDTH - self::MARGIN - self::OUTER_BORDER;

    /**
     * Height reserved for the receipt's information block. Mirrors the vertical rhythm of
     * the payment part (QR code plus the margin above and below it) - the receipt has no
     * QR code of its own, so this is stated as its own value.
     */
    public const float RECEIPT_INFO_HEIGHT = 56.0;

    /**
     * X of the information column in the payment part - right of the QR code.
     */
    public const float PAYMENT_INFO_X = self::RECEIPT_WIDTH + self::MARGIN + self::QR_SIZE + self::MARGIN;

    public const float PAYMENT_INFO_WIDTH = self::A4_WIDTH - self::PAYMENT_INFO_X - self::OUTER_BORDER;

    /**
     * Height available for the payment part's information block: everything above the
     * amount row.
     */
    public const float PAYMENT_INFO_HEIGHT = self::PART_HEIGHT - 2 * self::MARGIN - self::AMOUNT_ROW_HEIGHT;

    public const float AMOUNT_ROW_HEIGHT = 19.0;

    // endregion

    // region QR code

    public const float QR_SIZE = 46.0;

    /**
     * The Swiss cross, centred on the QR code.
     */
    public const float CROSS_SIZE = 7.0;

    /**
     * Width of the scissors glyph, which sits directly above the fold line.
     */
    public const float SCISSORS_SIZE = 5.0;

    // endregion

    // region rows

    /**
     * Height of a single label or value row.
     */
    public const float LABEL_HEIGHT = 4.0;

    /**
     * Vertical step from a label to the value below it, in the amount section.
     *
     * A label and its value are consecutive lines with no extra space between them - the
     * 5 mm of air in this layout belongs *after* a block, not inside one. Measured off the
     * reference layout in the QR-bill Style Guide (page 9, which is drawn 1:1): heading to
     * value is 9.39 pt there for the amount section and 9.05 pt in the information blocks,
     * against 23.95 pt from a block's last value to the next heading - so one line advance
     * plus about 5 mm.
     *
     * 3 mm renders at 3.08 mm here, which is that line advance scaled to the type this
     * bundle uses (one point smaller than the Style Guide's throughout).
     */
    public const float ROW_HEIGHT = 3.0;

    /**
     * Vertical step past a part title.
     */
    public const float TITLE_HEIGHT = 5.0;

    /**
     * Width of the "CHF" currency column.
     */
    public const float CURRENCY_COLUMN_WIDTH = 10.0;

    /**
     * Width of the printed amount column.
     */
    public const float AMOUNT_COLUMN_WIDTH = 30.0;

    /**
     * X of the amount column in the receipt.
     */
    public const float RECEIPT_AMOUNT_X = self::RECEIPT_WIDTH - self::MARGIN - self::AMOUNT_COLUMN_WIDTH;

    /**
     * Height of the right-aligned "Annahmestelle" row.
     */
    public const float ACCEPTANCE_POINT_HEIGHT = 19.0;

    // endregion

    // region corner-marked fill-in fields

    public const int RECEIPT_AMOUNT_BOX_WIDTH = 30;

    public const int RECEIPT_AMOUNT_BOX_HEIGHT = 10;

    public const int RECEIPT_PAYER_BOX_WIDTH = 52;

    public const int RECEIPT_PAYER_BOX_HEIGHT = 20;

    public const int PAYMENT_AMOUNT_BOX_WIDTH = 40;

    public const int PAYMENT_AMOUNT_BOX_HEIGHT = 15;

    public const int PAYMENT_PAYER_BOX_WIDTH = 65;

    public const int PAYMENT_PAYER_BOX_HEIGHT = 25;

    // endregion

    // region type sizes

    /**
     * The titles "Empfangsschein" and "Zahlteil" - the one exception both parts share.
     */
    public const float FONT_SIZE_TITLE = 11.0;

    /**
     * Body text of the payment part.
     *
     * Chapter 3.4 allows 6 to 10 pt here and recommends 10 pt, with headings 2 pt smaller.
     * This bundle sets 9/7 instead, one point below the recommendation, because the
     * recommendation carries a condition the larger sizes cannot meet: "it must be ensured
     * that all the required information can be shown in the visible section". A fully
     * populated bill - reference, subject and complete addresses for both parties -
     * measures 77.71 mm at 10/8 pt against the {@see PAYMENT_INFO_HEIGHT} of 76 mm, and
     * would run into the amount row. At 9/7 pt it measures 69.94 mm and fits.
     *
     * Locked by `EsrRenderingTest::testRecommendedPaymentTypeSizesWouldNotFit()`. Do not
     * "correct" these to 10/8 without re-measuring.
     */
    public const float FONT_SIZE_PAYMENT = 9.0;

    /**
     * Body text of the receipt.
     *
     * Chapter 3.4 states this one outright rather than as a range: 8 pt for the values and
     * 6 pt for the headings. Both are met exactly.
     */
    public const float FONT_SIZE_RECEIPT = 8.0;

    /**
     * The bold "Währung / Betrag" labels, 2 pt below their values as chapter 3.4 requires.
     */
    public const float FONT_SIZE_PAYMENT_LABEL = self::FONT_SIZE_PAYMENT - 2;

    public const float FONT_SIZE_RECEIPT_LABEL = self::FONT_SIZE_RECEIPT - 2;

    /**
     * Headings inside the printed information blocks, likewise 2 pt below their values.
     *
     * Stated separately from the label sizes above: they happen to match today, but they
     * are set in HTML rather than selected on the document, and nothing ties the two
     * together.
     */
    public const float FONT_SIZE_PAYMENT_HEADING = self::FONT_SIZE_PAYMENT - 2;

    public const float FONT_SIZE_RECEIPT_HEADING = self::FONT_SIZE_RECEIPT - 2;

    // endregion
}
