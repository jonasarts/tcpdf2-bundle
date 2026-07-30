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
 * ({@see QrPayload}), the printed blocks are composed ({@see EsrHtmlBlocks}) and the asset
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
        // No setHtmlVSpace() here on purpose. The legacy engine needed
        //   ['h1' => [['h' => 0.5, 'n' => 1], []], 'p' => [['h' => 0, 'n' => 0], ...]]
        // to squeeze the block into the 56 mm available in the receipt. tc-lib-pdf reads those
        // numbers differently: applying them *adds* about 6 mm and the block then collides with
        // the amount row below it. Its own defaults render the same content at 50 mm, which
        // restores the gap the legacy output had.

        self::drawSeparators($pdf, $scissorsAsset);
        self::drawReceipt($pdf, $bill);
        self::drawPaymentPart($pdf, $bill, $crossAsset);
    }

    /**
     * The tear-off fold line, the split between the two parts, and the scissors glyph.
     */
    private static function drawSeparators(TCPDF $pdf, string $scissorsAsset): void
    {
        $y = EsrLayout::TOP;

        $pdf->drawLine(0, $y, EsrLayout::A4_WIDTH, $y);
        $pdf->drawLine(EsrLayout::RECEIPT_WIDTH, $y, EsrLayout::RECEIPT_WIDTH, EsrLayout::A4_HEIGHT);

        $pdf->drawImage($scissorsAsset, EsrLayout::OUTER_BORDER, $y - EsrLayout::SCISSORS_SIZE, EsrLayout::SCISSORS_SIZE);
    }

    /**
     * Empfangsschein - the left part the payer keeps.
     */
    private static function drawReceipt(TCPDF $pdf, EsrBill $bill): void
    {
        $html = EsrHtmlBlocks::receipt($bill);

        $x = EsrLayout::OUTER_BORDER;
        $y = EsrLayout::TOP;

        // - Titel
        $y += EsrLayout::MARGIN;
        $pdf->setFont('helvetica', 'B', EsrLayout::FONT_SIZE_TITLE);
        $pdf->drawText('Empfangsschein', $x, $y, EsrLayout::RECEIPT_CONTENT_WIDTH, EsrLayout::LABEL_HEIGHT);
        $pdf->setFont('helvetica', '', EsrLayout::FONT_SIZE_RECEIPT);

        // - Angaben
        $y += EsrLayout::TITLE_HEIGHT;
        $pdf->addHTMLCell($html, $x, $y, EsrLayout::RECEIPT_CONTENT_WIDTH, EsrLayout::RECEIPT_INFO_HEIGHT);

        // no payer -> fill-in box, placed below the block just drawn
        if (!$bill->sender->hasName()) {
            $blockHeight = $pdf->measureHtmlHeight($html, EsrLayout::RECEIPT_CONTENT_WIDTH);

            $pdf->drawCornerRect($x - 2, $y + $blockHeight, EsrLayout::RECEIPT_PAYER_BOX_WIDTH, EsrLayout::RECEIPT_PAYER_BOX_HEIGHT);
        }

        // - Betrag
        $y += EsrLayout::RECEIPT_INFO_HEIGHT;
        $pdf->setFont('helvetica', 'B', EsrLayout::FONT_SIZE_RECEIPT_LABEL);
        $pdf->drawText('Währung', $x, $y, EsrLayout::RECEIPT_CONTENT_WIDTH, EsrLayout::LABEL_HEIGHT);
        $pdf->drawText('Betrag', EsrLayout::RECEIPT_AMOUNT_X, $y, EsrLayout::RECEIPT_CONTENT_WIDTH, EsrLayout::LABEL_HEIGHT);
        $pdf->setFont('helvetica', '', EsrLayout::FONT_SIZE_RECEIPT);
        $pdf->drawText('CHF', $x, $y + EsrLayout::ROW_HEIGHT, EsrLayout::CURRENCY_COLUMN_WIDTH, EsrLayout::LABEL_HEIGHT);

        if ($bill->hasAmount()) {
            $pdf->drawText($bill->amountPrinted, EsrLayout::RECEIPT_AMOUNT_X, $y + EsrLayout::ROW_HEIGHT, EsrLayout::AMOUNT_COLUMN_WIDTH, EsrLayout::LABEL_HEIGHT);

            return;
        }

        $pdf->drawCornerRect(EsrLayout::RECEIPT_AMOUNT_X, $y + 4, EsrLayout::RECEIPT_AMOUNT_BOX_WIDTH, EsrLayout::RECEIPT_AMOUNT_BOX_HEIGHT);

        // - Annahmestelle, below the amount box just drawn
        $y += 15;
        $pdf->setFont('helvetica', 'B', EsrLayout::FONT_SIZE_RECEIPT_LABEL);
        $pdf->drawText('Annahmestelle  ', $x, $y, EsrLayout::RECEIPT_CONTENT_WIDTH, EsrLayout::ACCEPTANCE_POINT_HEIGHT, 'R');
    }

    /**
     * Zahlteil - the right part, carrying the QR code.
     */
    private static function drawPaymentPart(TCPDF $pdf, EsrBill $bill, string $crossAsset): void
    {
        $html = EsrHtmlBlocks::payment($bill);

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
        $pdf->drawText('Währung       Betrag', $x, $y, EsrLayout::QR_SIZE + EsrLayout::MARGIN, EsrLayout::LABEL_HEIGHT);
        $pdf->setFont('helvetica', '', EsrLayout::FONT_SIZE_PAYMENT);
        $pdf->drawText('CHF', $x, $y + EsrLayout::ROW_HEIGHT, EsrLayout::CURRENCY_COLUMN_WIDTH, EsrLayout::LABEL_HEIGHT);

        if ($bill->hasAmount()) {
            $pdf->drawText($bill->amountPrinted, $x + EsrLayout::MARGIN + 11, $y + EsrLayout::ROW_HEIGHT, EsrLayout::AMOUNT_COLUMN_WIDTH, EsrLayout::LABEL_HEIGHT);
        } else {
            $pdf->drawCornerRect($x + EsrLayout::QR_SIZE + EsrLayout::MARGIN - EsrLayout::PAYMENT_AMOUNT_BOX_WIDTH, $y + 4, EsrLayout::PAYMENT_AMOUNT_BOX_WIDTH, EsrLayout::PAYMENT_AMOUNT_BOX_HEIGHT);
        }

        // - Angaben - the information column starts back at the top of the part
        $y = EsrLayout::TOP + EsrLayout::MARGIN;
        $pdf->setFont('helvetica', '', EsrLayout::FONT_SIZE_PAYMENT);
        $pdf->addHTMLCell($html, EsrLayout::PAYMENT_INFO_X, $y, EsrLayout::PAYMENT_INFO_WIDTH, EsrLayout::PAYMENT_INFO_HEIGHT);

        // no payer -> fill-in box, placed below the block just drawn
        if (!$bill->sender->hasName()) {
            $blockHeight = $pdf->measureHtmlHeight($html, EsrLayout::PAYMENT_INFO_WIDTH);

            $pdf->drawCornerRect(EsrLayout::PAYMENT_INFO_X, $y + $blockHeight, EsrLayout::PAYMENT_PAYER_BOX_WIDTH, EsrLayout::PAYMENT_PAYER_BOX_HEIGHT);
        }
    }
}
