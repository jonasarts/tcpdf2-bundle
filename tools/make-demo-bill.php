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

/*
 * Renders a demo QR-bill for looking at.
 *
 * The test suite asserts millimetres; this produces something to hold against an envelope
 * and against the SIX Style Guide. Three pages, one per case worth eyeballing:
 *
 *   1. a complete invoice - address box with franking row, invoice text, QR-bill footer
 *   2. an open bill - no amount, no payer, so the corner-marked fill-in fields show
 *   3. a Creditor Reference (SCOR) - printed in blocks of four, settled through the IBAN
 *
 * Usage:
 *   php tools/make-demo-bill.php [target.pdf]
 *
 * Without an argument it writes to ~/Downloads when that exists, otherwise to the current
 * directory.
 */

use jonasarts\Bundle\TCPDFBundle\TCPDF\Dto\Address;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Dto\AddressBoxOptions;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Dto\EsrPayment;
use jonasarts\Bundle\TCPDFBundle\TCPDF\PDFHelper;
use jonasarts\Bundle\TCPDFBundle\TCPDF\TCPDF;
use jonasarts\SwissQrBill\Party\AddressType;

$autoload = __DIR__.'/../vendor/autoload.php';

if (!is_file($autoload)) {
    fwrite(\STDERR, "Dependencies are missing - run \"composer install\" first.\n");

    exit(1);
}

require $autoload;

$target = $argv[1] ?? defaultTarget();

$creditor = Address::structured('Robert Schneider AG', 'Rue du Lac', '1268', '2501', 'Biel', 'CH');
$debtor = Address::structured('Pia-Maria Rutschmann-Schnyder', 'Grosse Marktgasse', '28', '9400', 'Rorschach', 'CH');
$noDebtor = Address::structured('', null, null, null, null, 'CH');

$pdf = TCPDF::createA4();
$pdf->addPage();

// --- page 1: a complete invoice ------------------------------------------------------

PDFHelper::addAddressBox(
    $pdf,
    'C5',
    "Pia-Maria Rutschmann-Schnyder\nGrosse Marktgasse 28\n9400 Rorschach",
    new AddressBoxOptions(pp: 'P.P.', sender: 'CH-2501 Biel'),
);

$pdf->setFont('helvetica', 'B', 14);
$pdf->drawText('Robert Schneider AG', 20, 20, 100, 6);
$pdf->setFont('helvetica', '', 9);
$pdf->drawMultiCell("Rue du Lac 1268\n2501 Biel", 20, 27, 100, 10);

$pdf->setFont('helvetica', 'B', 12);
$pdf->drawText('Rechnung 2026-0042', 20, 100, 120, 6);
$pdf->setFont('helvetica', '', 10);
$pdf->drawMultiCell(
    "Biel, 31.07.2026\n\n"
    ."Beratung Juni 2026            1'500.00\n"
    ."Umsetzung Juni 2026             350.00\n"
    ."MWST 8.1%                       147.00\n"
    ."------------------------------------\n"
    ."Total CHF                     1'997.00\n\n"
    .'Zahlbar innert 30 Tagen.',
    20,
    112,
    120,
    60,
);

$pdf->addEsrPaymentFooter(
    new EsrPayment(
        mode: AddressType::STRUCTURED,
        qrIban: 'CH4431999123000889012',
        iban: 'CH5800791123000889012',
        amount: 199700,
        reference: '210000000003139471430009017',
        subject: 'Rechnung 2026-0042',
    ),
    $creditor,
    $debtor,
);

// --- page 2: an open bill ------------------------------------------------------------

$pdf->addEsrPaymentPage(
    new EsrPayment(
        mode: AddressType::STRUCTURED,
        qrIban: 'CH4431999123000889012',
        iban: 'CH5800791123000889012',
    ),
    $creditor,
    $noDebtor,
);

caption($pdf, 'Offene Rechnung', 'Ohne Betrag und ohne Zahlungspflichtigen: die Eckmarken zeigen die Felder zum Ausfüllen von Hand.');

// --- page 3: a Creditor Reference ----------------------------------------------------

$pdf->addEsrPaymentPage(
    new EsrPayment(
        mode: AddressType::STRUCTURED,
        qrIban: 'CH4431999123000889012',
        iban: 'CH5800791123000889012',
        amount: 42050,
        reference: 'RF18539007547034',
        subject: 'Creditor Reference nach ISO 11649',
    ),
    $creditor,
    $debtor,
);

caption($pdf, 'Creditor Reference (SCOR)', 'In Vierergruppen gedruckt statt in Fünfergruppen, und über die normale IBAN abgewickelt - der Standard verbietet hier die QR-IBAN.');

file_put_contents($target, $pdf->getOutPDFString());

printf('%s%s%d pages, %d KB%s', $target, \PHP_EOL, $pdf->getNumPages(), (int) round(filesize($target) / 1024), \PHP_EOL);

/**
 * A heading and a sentence above the bill, so a page explains itself.
 */
function caption(TCPDF $pdf, string $title, string $note): void
{
    $pdf->setFont('helvetica', 'B', 12);
    $pdf->drawText($title, 20, 30, 170, 6);
    $pdf->setFont('helvetica', '', 9);
    $pdf->drawMultiCell($note, 20, 38, 170, 10);
}

/**
 * ~/Downloads when it exists - that is where these end up being looked at - otherwise the
 * current directory.
 */
function defaultTarget(): string
{
    $home = getenv('HOME');
    $downloads = false === $home ? null : $home.'/Downloads';

    $directory = null !== $downloads && is_dir($downloads) ? $downloads : getcwd();

    return ($directory ?: '.').'/qr-rechnung-test.pdf';
}
