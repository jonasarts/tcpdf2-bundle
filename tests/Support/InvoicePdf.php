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

namespace jonasarts\Bundle\TCPDFBundle\Tests\Support;

use jonasarts\Bundle\TCPDFBundle\TCPDF\TCPDF;

/**
 * The subclass shown in docs/02-basic-usage.md ("Extending the service"), kept identical
 * apart from its namespace so ExtensionPointTest proves the documented example works.
 */
final class InvoicePdf extends TCPDF
{
    public function __construct()
    {
        parent::__construct('P', 'mm', 'A4');

        $this->registerFooter(fn (int $pid): string => $this->getTextCell('Page '.($pid + 1), $pid, 0, 285, $this->getPageWidth(), 5, halign: 'C'));
    }

    public function addLetterhead(string $company): void
    {
        $this->setFont('helvetica', 'B', 14);
        $this->drawText($company, 20, 15, 170, 6);
        $this->setFont('helvetica', '', 10);
    }
}
