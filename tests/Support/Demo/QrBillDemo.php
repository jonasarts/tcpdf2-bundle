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

use jonasarts\Bundle\TCPDFBundle\TCPDF\Esr\EsrBillRenderer;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Esr\EsrLayout;
use jonasarts\Bundle\TCPDFBundle\TCPDF\TCPDF;
use jonasarts\SwissQrBill\Exception\InvalidQrBillException;
use jonasarts\SwissQrBill\Mode;
use jonasarts\SwissQrBill\Party\AddressType;
use jonasarts\SwissQrBill\Party\Party;
use jonasarts\SwissQrBill\QrBill;
use jonasarts\SwissQrBill\Reference\ReferenceType;
use jonasarts\SwissQrBill\Validation\Violation;

/**
 * Every variant of a Swiss QR-bill in one PDF, one payment part per page, for looking at
 * the layout. Served by {@see QrBillDemoController}; dev-only, never shipped.
 *
 * The matrix is address type (S, K) x currency (CHF, EUR) x reference (QRR, SCOR, NON) x
 * amount (given, open) x debtor (given, empty "Zahlbar durch" box): 48 combinations. A
 * combination the standard forbids is skipped and listed on the summary page with the
 * reason `jonasarts/swiss-qr-bill` gives: each one is first built as an S bill in strict
 * mode, so the library, not this class, decides what is valid. Today that removes the 8
 * QR references in EUR (IG 2.4: a QR reference only with CHF), which leaves 40 pages plus
 * the summary.
 *
 * Address type K: the bundle accepts only the strict mode since 9.0, and the strict mode
 * rejects K (IG 2.3, in force since 21 November 2025). The K bills are therefore built
 * with the library's deprecated lenient mode and handed straight to
 * {@see EsrBillRenderer::render()}; every K page carries a watermark across the payment
 * part, so nobody takes it for a usable bill.
 *
 * Test data: the samples of the SIX Implementation Guidelines.
 */
final class QrBillDemo
{
    public const string QR_IBAN = 'CH4431999123000889012';

    public const string IBAN = 'CH5800791123000889012';

    public const string QR_REFERENCE = '210000000003139471430009017';

    public const string CREDITOR_REFERENCE = 'RF18539007547034';

    /** 1 949.75, in centimes. */
    public const int AMOUNT = 194975;

    public const string SUBJECT = 'Auftrag vom 15.06.2020';

    public const string WATERMARK = "K - DEPRECATED\nNICHT VERWENDEN";

    /**
     * Every combination, valid or not, in page order.
     *
     * @return list<QrBillVariant>
     */
    public static function matrix(): array
    {
        $variants = [];

        foreach ([AddressType::STRUCTURED, AddressType::COMBINED] as $addressType) {
            foreach (['CHF', 'EUR'] as $currency) {
                foreach ([ReferenceType::QRR, ReferenceType::SCOR, ReferenceType::NON] as $referenceType) {
                    foreach ([true, false] as $withAmount) {
                        foreach ([true, false] as $withDebtor) {
                            $variants[] = new QrBillVariant($addressType, $currency, $referenceType, $withAmount, $withDebtor);
                        }
                    }
                }
            }
        }

        return $variants;
    }

    /**
     * The matrix split into the bills to render and the combinations the standard forbids.
     *
     * @return array{rendered: list<array{variant: QrBillVariant, bill: QrBill}>, skipped: list<array{variant: QrBillVariant, reason: string}>}
     */
    public static function bills(): array
    {
        $rendered = [];
        $skipped = [];

        foreach (self::matrix() as $variant) {
            try {
                // valid apart from the address type? K is rejected by strict mode as such
                $bill = self::bill($variant, AddressType::STRUCTURED, Mode::STRICT);
            } catch (InvalidQrBillException $e) {
                $skipped[] = ['variant' => $variant, 'reason' => self::reason($e)];

                continue;
            }

            if (AddressType::COMBINED === $variant->addressType) {
                $bill = self::bill($variant, AddressType::COMBINED, Mode::LENIENT);
            }

            $rendered[] = ['variant' => $variant, 'bill' => $bill];
        }

        return ['rendered' => $rendered, 'skipped' => $skipped];
    }

    /**
     * The demo document: a summary page, then one page per valid variant.
     */
    public static function render(): TCPDF
    {
        ['rendered' => $rendered, 'skipped' => $skipped] = self::bills();

        $pdf = TCPDF::createA4();
        self::summaryPage($pdf, $rendered, $skipped);

        $total = \count($rendered);
        foreach ($rendered as $index => ['variant' => $variant, 'bill' => $bill]) {
            $pdf->addPage();
            self::heading($pdf, $variant, $index + 1, $total);

            EsrBillRenderer::render($pdf, $bill, TCPDF::imagesPath().'/schere.png', TCPDF::imagesPath().'/ch-kreuz.png');

            if (AddressType::COMBINED === $variant->addressType) {
                self::watermark($pdf);
            }
        }

        return $pdf;
    }

    private static function bill(QrBillVariant $variant, AddressType $addressType, Mode $mode): QrBill
    {
        $combined = AddressType::COMBINED === $addressType;

        $creditor = $combined
            ? new Party('Robert Schneider AG', addressLine1: 'Rue du Lac 1268', addressLine2: '2501 Biel')
            : Party::structured('Robert Schneider AG', 'Rue du Lac', '1268', '2501', 'Biel');

        $debtor = match (true) {
            !$variant->withDebtor => new Party(''),
            $combined => new Party('Pia-Maria Rutschmann-Schnyder', addressLine1: 'Grosse Marktgasse 28', addressLine2: '9400 Rorschach'),
            default => Party::structured('Pia-Maria Rutschmann-Schnyder', 'Grosse Marktgasse', '28', '9400', 'Rorschach'),
        };

        $reference = match ($variant->referenceType) {
            ReferenceType::QRR => self::QR_REFERENCE,
            ReferenceType::SCOR => self::CREDITOR_REFERENCE,
            ReferenceType::NON => null,
        };

        return QrBill::create(
            $addressType,
            $creditor,
            $debtor,
            self::QR_IBAN,
            self::IBAN,
            $variant->withAmount ? self::AMOUNT : null,
            $reference,
            self::SUBJECT,
            $mode,
            $variant->currency,
        );
    }

    private static function reason(InvalidQrBillException $e): string
    {
        return implode('; ', array_map(
            static fn (Violation $violation): string => $violation->field.': '.$violation->detail,
            $e->violations,
        ));
    }

    /**
     * @param list<array{variant: QrBillVariant, bill: QrBill}>   $rendered
     * @param list<array{variant: QrBillVariant, reason: string}> $skipped
     */
    private static function summaryPage(TCPDF $pdf, array $rendered, array $skipped): void
    {
        $pdf->addPage();

        $pdf->setFont('helvetica', 'B', 14);
        $pdf->drawText('QR-Rechnung: alle Varianten', 20, 15, 170, 7);

        $pdf->setFont('helvetica', '', 9);
        $pdf->drawMultiCell(
            \sprintf(
                "%d Kombinationen (Adresstyp S/K x Währung CHF/EUR x Referenz QRR/SCOR/NON x mit/ohne Betrag x mit/ohne Zahlungspflichtigen), davon %d gerendert und %d ausgelassen, weil der Standard sie verbietet. Testdaten: die Beispiele der SIX Implementation Guidelines.\n"
                .'Adresstyp K ist seit IG 2.3 (21.11.2025) nicht mehr zulässig und in jonasarts/swiss-qr-bill deprecated (Entfernung in 3.0). Die K-Seiten sind mit dem Lenient-Modus der Library erzeugt und tragen ein Wasserzeichen.',
                \count($rendered) + \count($skipped),
                \count($rendered),
                \count($skipped),
            ),
            20,
            24,
            170,
            20,
        );

        $y = 48.0;
        $pdf->setFont('helvetica', 'B', 10);
        $pdf->drawText('Gerendert', 20, $y, 170, 5);
        $y += 6;

        $pdf->setFont('helvetica', '', 8);
        foreach ($rendered as $index => ['variant' => $variant]) {
            $pdf->drawText('Seite '.($index + 2), 20, $y, 18, 4);
            $pdf->drawText($variant->label(), 38, $y, 152, 4);
            $y += 4;
        }

        $y += 4;
        $pdf->setFont('helvetica', 'B', 10);
        $pdf->drawText('Ausgelassen', 20, $y, 170, 5);
        $y += 6;

        $pdf->setFont('helvetica', '', 8);
        $reasons = [];
        foreach ($skipped as ['variant' => $variant, 'reason' => $reason]) {
            $pdf->drawText($variant->label(), 38, $y, 152, 4);
            $y += 4;
            $reasons[$reason] = true;
        }

        $pdf->drawMultiCell('Grund (jonasarts/swiss-qr-bill, strikter Modus): '.implode("\n", array_keys($reasons)), 20, $y + 2, 170, 10);
    }

    private static function heading(TCPDF $pdf, QrBillVariant $variant, int $number, int $total): void
    {
        $pdf->setFont('helvetica', 'B', 12);
        $pdf->drawText(\sprintf('Variante %d/%d: %s', $number, $total, $variant->label()), 20, 20, 170, 6);

        $pdf->setFont('helvetica', '', 9);
        $pdf->drawMultiCell($variant->description().'.', 20, 28, 170, 10);
    }

    /**
     * A large, bold, diagonal, semi-transparent warning across the payment part (the right
     * 148 mm of the bottom 105 mm), drawn last so it lies on top but leaves the bill readable.
     */
    private static function watermark(TCPDF $pdf): void
    {
        $centreX = (EsrLayout::RECEIPT_WIDTH + EsrLayout::A4_WIDTH) / 2;
        $centreY = round($pdf->getPageHeight(), 2) - EsrLayout::PART_HEIGHT / 2;

        $pdf->setFont('helvetica', 'B', 34);
        $text = $pdf->getTextCell(self::WATERMARK, $centreX - 100, $centreY - 18, 200, 36, valign: 'C', halign: 'C', drawcell: false);

        $pdf->page->addContent(
            $pdf->graph->getStartTransform()
            .$pdf->graph->getAlpha(0.3)
            .$pdf->graph->getStyleCmd(['fillColor' => 'red'])
            .$pdf->graph->getRotation(35, $centreX, $centreY)
            .$text
            .$pdf->graph->getStopTransform(),
        );
    }
}
