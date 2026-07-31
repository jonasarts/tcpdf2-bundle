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
 * The printed information blocks of a QR-bill, as the small HTML subset the engine
 * renders into a cell.
 *
 * The receipt and the payment part show the same thing at different sizes; the payment
 * part adds the "Zusätzliche Informationen" section. One definition serves both.
 *
 * Every dynamic value is HTML-escaped: master data must not be able to inject markup
 * into the rendered document.
 */
abstract class EsrHtmlBlocks
{
    /**
     * The block shown on the receipt (left part).
     */
    public static function receipt(EsrBill $bill): string
    {
        return self::build($bill, EsrLayout::FONT_SIZE_RECEIPT_HEADING, includeSubject: false);
    }

    /**
     * The block shown on the payment part (right part), including the subject.
     */
    public static function payment(EsrBill $bill): string
    {
        return self::build($bill, EsrLayout::FONT_SIZE_PAYMENT_HEADING, includeSubject: true);
    }

    private static function build(EsrBill $bill, float $headingSize, bool $includeSubject): string
    {
        $html = self::heading('Konto / Zahlbar an', $headingSize);
        $html .= self::paragraph([
            $bill->ibanFormatted,
            $bill->recipient->name,
            ...$bill->recipient->displayLines($bill->mode),
        ]);

        if ($bill->hasReference()) {
            $html .= self::heading('Referenz', $headingSize);
            $html .= self::paragraph([$bill->referenceFormatted]);
        }

        if ($includeSubject && $bill->hasSubject()) {
            $html .= self::heading('Zusätzliche Informationen', $headingSize);
            $html .= self::paragraph([$bill->subject]);
        }

        // the heading stands even without a payer - the area below it is then filled in
        // by hand, framed by the corner marks the renderer draws
        $html .= self::heading('Zahlbar durch', $headingSize);

        if ($bill->sender->hasName()) {
            $html .= self::paragraph([
                $bill->sender->name,
                ...$bill->sender->displayLines($bill->mode),
            ]);
        }

        return $html;
    }

    private static function heading(string $text, float $size): string
    {
        return sprintf('<h1 style="font-size: %gpt; font-weight: bold;">%s</h1>', $size, self::escape($text));
    }

    /**
     * @param list<string> $lines
     */
    private static function paragraph(array $lines): string
    {
        return '<p>'.implode("<br>\n", array_map(self::escape(...), $lines)).'</p>';
    }

    private static function escape(?string $value): string
    {
        return htmlspecialchars($value ?? '', \ENT_QUOTES, 'UTF-8');
    }
}
