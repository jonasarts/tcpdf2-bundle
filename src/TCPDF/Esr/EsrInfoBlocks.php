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

use jonasarts\SwissQrBill\QrBill;

/**
 * The information section of a QR-bill, as the sequence of labelled blocks it consists of.
 *
 * The receipt and the payment part show the same thing; the payment part adds the
 * "Zusätzliche Informationen" block. One definition serves both.
 *
 * The values and their print forms come from {@see QrBill} of `jonasarts/swiss-qr-bill`;
 * the deprecated {@see EsrBill} is read through the bill it wraps.
 */
abstract class EsrInfoBlocks
{
    /**
     * The blocks shown on the receipt (left part).
     *
     * @return list<EsrInfoBlock>
     */
    public static function receipt(QrBill|EsrBill $bill): array
    {
        return self::build($bill, includeSubject: false);
    }

    /**
     * The blocks shown on the payment part (right part), including the subject.
     *
     * @return list<EsrInfoBlock>
     */
    public static function payment(QrBill|EsrBill $bill): array
    {
        return self::build($bill, includeSubject: true);
    }

    /**
     * @return list<EsrInfoBlock>
     */
    private static function build(QrBill|EsrBill $bill, bool $includeSubject): array
    {
        if ($bill instanceof EsrBill) {
            $bill = $bill->toQrBill();
        }

        $blocks = [new EsrInfoBlock('Konto / Zahlbar an', [
            $bill->ibanFormatted,
            $bill->recipient->name,
            ...$bill->recipient->displayLines($bill->addressType),
        ], nameLine: 1)];

        if ($bill->hasReference()) {
            $blocks[] = new EsrInfoBlock('Referenz', [$bill->referenceFormatted]);
        }

        if ($includeSubject && $bill->hasSubject()) {
            $blocks[] = new EsrInfoBlock('Zusätzliche Informationen', [$bill->subject], message: true);
        }

        // Style Guide, "Präzise Masse für Leerfelder": without a payer in the Swiss QR Code
        // the heading reads "Zahlbar durch (Name/Adresse)", and the area below it is left
        // blank for the payer to fill in.
        $blocks[] = $bill->sender->hasName()
            ? new EsrInfoBlock('Zahlbar durch', [
                $bill->sender->name,
                ...$bill->sender->displayLines($bill->addressType),
            ], nameLine: 0)
            : new EsrInfoBlock('Zahlbar durch (Name/Adresse)');

        return $blocks;
    }
}
