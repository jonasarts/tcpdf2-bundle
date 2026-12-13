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

namespace jonasarts\Bundle\TCPDFBundle\TCPDF\Layout;

use jonasarts\Bundle\TCPDFBundle\TCPDF\Dto\AddressBoxOptions;
use jonasarts\Bundle\TCPDFBundle\TCPDF\TCPDF;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Types\Align;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Types\Rect;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Types\VAlign;

/**
 * Places a recipient address for a window envelope or a print service's address area.
 *
 * The millimetre coordinates this produces are a layout contract with the envelopes and
 * with Pingen, and are locked by `tests/Unit/AddressBoxTest.php`.
 */
abstract class AddressBoxRenderer
{
    private const string FONT_LIGHT = 'helvetica';

    private const string FONT_BOLD = 'helveticaB';

    /**
     * Extra leading between address lines.
     *
     * Replaces the legacy `setCellHeightRatio(1.25)`, which scaled the line height by a
     * factor; the engine takes an absolute amount instead. At 11pt (~3.9 mm) a factor of
     * 1.25 adds roughly one millimetre.
     */
    private const float LINE_SPACE = 1.0;

    /**
     * Height of one address row, and of the franking row above it.
     */
    private const float ROW_HEIGHT = 5.0;

    /**
     * Gap between the franking row and the first address line.
     */
    private const float FRANKING_GAP = 3.0;

    /**
     * Width of the "P.P." mark and of the "POST CH AG" column framing the franking row.
     */
    private const float FRANKING_MARK_WIDTH = 9.0;

    private const float FRANKING_POST_WIDTH = 21.0;

    public static function render(TCPDF $pdf, AddressBoxFormat $format, string $address, ?AddressBoxOptions $options = null): void
    {
        $options ??= new AddressBoxOptions();
        $area = $format->area();

        if ($format->isPrescribedArea()) {
            self::drawPrescribed($pdf, $area, $address);
        } else {
            self::drawWindow($pdf, $area->copy()->inset(AddressBoxFormat::WINDOW_PADDING), $address, $options);
        }

        if ($options->debug) {
            $pdf->drawRect($area->x, $area->y, $area->width, $area->height);
        }
    }

    /**
     * The address as one block, filling the prescribed area exactly.
     */
    private static function drawPrescribed(TCPDF $pdf, Rect $area, string $address): void
    {
        $pdf->setFont(self::FONT_LIGHT, '', 11);
        $pdf->drawMultiCell($address, $area->x, $area->y, $area->width, $area->height, Align::LEFT->value, VAlign::TOP->value, self::LINE_SPACE);
    }

    /**
     * The envelope-window layout: an optional franking row, then the recipient with its
     * first line set apart from the rest.
     */
    private static function drawWindow(TCPDF $pdf, Rect $rect, string $address, AddressBoxOptions $options): void
    {
        if ($options->hasFrankingHeader()) {
            self::drawFrankingRow($pdf, $rect, $options);
        }

        // the address starts below the franking row whether or not one was drawn
        $offsetY = self::ROW_HEIGHT + self::FRANKING_GAP;

        $lines = explode("\n", $address);
        $firstLine = array_shift($lines);

        $pdf->setFont(self::FONT_LIGHT, '', 11);
        $pdf->setTextColor('black');
        $pdf->drawMultiCell($firstLine, $rect->x, $rect->y + $offsetY, $rect->width, self::ROW_HEIGHT, Align::LEFT->value, VAlign::TOP->value, self::LINE_SPACE);

        $offsetY += self::ROW_HEIGHT;

        $pdf->drawMultiCell(implode("\n", $lines), $rect->x, $rect->y + $offsetY, $rect->width, $rect->height, Align::LEFT->value, VAlign::TOP->value, self::LINE_SPACE);
    }

    /**
     * The "P.P." franking row: mark, sender line and the "POST CH AG" column, underlined.
     */
    private static function drawFrankingRow(TCPDF $pdf, Rect $rect, AddressBoxOptions $options): void
    {
        $pdf->drawLine($rect->x, $rect->y + self::ROW_HEIGHT, $rect->x + $rect->width, $rect->y + self::ROW_HEIGHT, 0.25);

        $senderWidth = $rect->width - self::FRANKING_MARK_WIDTH - self::FRANKING_POST_WIDTH;

        $pdf->setFont(self::FONT_BOLD, '', 11);
        $pdf->drawMultiCell($options->pp ?? '', $rect->x, $rect->y, self::FRANKING_MARK_WIDTH, self::ROW_HEIGHT, Align::LEFT->value, VAlign::BOTTOM->value, self::LINE_SPACE);

        $pdf->setFont(self::FONT_LIGHT, '', 9);
        $pdf->drawMultiCell($options->sender ?? '', $rect->x + self::FRANKING_MARK_WIDTH, $rect->y, $senderWidth, self::ROW_HEIGHT, Align::LEFT->value, VAlign::BOTTOM->value, self::LINE_SPACE);
        $pdf->drawMultiCell('POST CH AG', $rect->x + $rect->width - self::FRANKING_POST_WIDTH, $rect->y, self::FRANKING_POST_WIDTH, self::ROW_HEIGHT, Align::RIGHT->value, VAlign::BOTTOM->value, self::LINE_SPACE);
    }
}
