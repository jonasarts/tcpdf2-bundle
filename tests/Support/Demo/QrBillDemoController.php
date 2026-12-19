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

namespace jonasarts\Bundle\TCPDFBundle\Tests\Support\Demo;

use Symfony\Component\HttpFoundation\Response;

/**
 * GET /qr-bill-demo: every QR-bill variant as one inline PDF ({@see QrBillDemo}).
 *
 * Variants (one page each, after a summary page that lists them with their page numbers):
 * address type S and K x CHF and EUR x reference QRR, SCOR and NON x with and without
 * amount x with and without debtor - 48 combinations, of which 40 are rendered.
 *
 * Skipped: the 8 QR references in EUR (S and K, with and without amount and debtor). A QR
 * reference is only permitted with CHF (IG 2.4); `jonasarts/swiss-qr-bill` rejects them in
 * strict mode.
 *
 * Address type K is no longer permitted (IG 2.3, since 21 November 2025) and deprecated in
 * `jonasarts/swiss-qr-bill`; its pages are built in the library's lenient mode and carry a
 * "K - DEPRECATED / NICHT VERWENDEN" watermark.
 *
 * Dev-only: served by {@see QrBillDemoKernel}, see CONTRIBUTING.md.
 */
final class QrBillDemoController
{
    public function __invoke(): Response
    {
        $pdf = QrBillDemo::render();

        return new Response($pdf->getOutPDFString(), Response::HTTP_OK, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="qr-bill-variants.pdf"',
        ]);
    }
}
