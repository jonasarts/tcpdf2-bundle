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

namespace jonasarts\Bundle\TCPDFBundle\Tests\Unit;

use InvalidArgumentException;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Dto\Address;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Dto\EsrPayment;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Enum\EsrMode;
use jonasarts\Bundle\TCPDFBundle\TCPDF\PDFHelper;
use jonasarts\Bundle\TCPDFBundle\Tests\Support\TracingTCPDF;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The page-break behaviour and the validation contracts of the QR-bill entry points.
 *
 * Drawing itself is stubbed here - what is under test is when a page is started and which
 * input is rejected, not where anything lands.
 */
final class EsrEntryPointsTest extends TestCase
{
    /**
     * A4 has ample room, so the optional break must not fire.
     */
    public function testFooterKeepsTheCurrentPageWhenTheBillFits(): void
    {
        $pdf = new TracingTCPDF();
        $pdf->addPage();

        $pdf->addQrCodeEsrFooter(...$this->arguments());

        $this->assertSame(1, $pdf->getNumPages());
    }

    /**
     * A6 landscape is 105 mm tall - the bill needs 105 mm plus clearance, so the bill
     * moves to a page of its own.
     */
    public function testFooterStartsANewPageWhenTheBillDoesNotFit(): void
    {
        $pdf = new TracingTCPDF('L', 'mm', 'A6');
        $pdf->addPage();

        $pdf->addQrCodeEsrFooter(...$this->arguments());

        $this->assertSame(2, $pdf->getNumPages());
    }

    public function testFooterNeverBreaksWhenTheCallerOptsOut(): void
    {
        $pdf = new TracingTCPDF('L', 'mm', 'A6');
        $pdf->addPage();

        $pdf->addQrCodeEsrFooter(...[...$this->arguments(), 'use_optional_page_break' => false]);

        $this->assertSame(1, $pdf->getNumPages());
    }

    /**
     * The page variant always starts a page, whether or not the bill would have fitted.
     */
    public function testPageVariantAlwaysStartsAPage(): void
    {
        $pdf = new TracingTCPDF();
        $pdf->addPage();

        $pdf->addQrCodeEsrPage(...$this->arguments());

        $this->assertSame(2, $pdf->getNumPages());
    }

    /**
     * The typed entry points take the same decisions as the positional ones: for every
     * paper size and orientation, with and without the optional break, they start the same
     * pages and draw the same bill.
     */
    public function testTypedEntryPointsBehaveLikeThePositionalOnes(): void
    {
        $payment = new EsrPayment(
            mode: EsrMode::MODE_S,
            qrIban: 'CH4431999123000889012',
            iban: 'CH5800791123000889012',
            amount: 199700,
            reference: '210000000003139471430009017',
            subject: 'Order from 15.06.2026',
        );
        $recipient = Address::structured('Robert Schneider AG', 'Rue du Lac', '1268', '2501', 'Biel', 'CH');
        $sender = Address::structured('Pia Rutschmann', 'Grosse Marktgasse', '28', '9400', 'Rorschach', 'CH');

        foreach (['A3', 'A4', 'A5', 'A6'] as $format) {
            foreach (['P', 'L'] as $orientation) {
                $case = $format.' '.$orientation;

                foreach ([true, false] as $break) {
                    $positional = $this->startedDocument($format, $orientation);
                    $positional->addQrCodeEsrFooter(...[...$this->arguments(), 'use_optional_page_break' => $break]);

                    $typed = $this->startedDocument($format, $orientation);
                    $typed->addEsrPaymentFooter($payment, $recipient, $sender, $break);

                    $this->assertSame($positional->getNumPages(), $typed->getNumPages(), $case.' footer, break '.var_export($break, true));
                    $this->assertSame($positional->trace, $typed->trace, $case.' footer, break '.var_export($break, true));
                }

                $positional = $this->startedDocument($format, $orientation);
                $positional->addQrCodeEsrPage(...$this->arguments());

                $typed = $this->startedDocument($format, $orientation);
                $typed->addEsrPaymentPage($payment, $recipient, $sender);

                $this->assertSame($positional->getNumPages(), $typed->getNumPages(), $case.' page');
                $this->assertSame($positional->trace, $typed->trace, $case.' page');
            }
        }
    }

    /**
     * The mode may be given as the enum as well as its letter.
     */
    public function testModeMayBeGivenAsTheEnum(): void
    {
        foreach (EsrMode::cases() as $mode) {
            $byLetter = $this->startedDocument('A4', 'P');
            PDFHelper::addQrCodeEsr($byLetter, ...[...$this->arguments(), 'mode' => $mode->value]);

            $byEnum = $this->startedDocument('A4', 'P');
            PDFHelper::addQrCodeEsr($byEnum, ...[...$this->arguments(), 'mode' => $mode]);

            $this->assertSame($byLetter->trace, $byEnum->trace, $mode->name);
        }
    }

    public function testInvalidModeIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid ESR mode "X", expected "S" or "K"');

        PDFHelper::addQrCodeEsr(new TracingTCPDF(), ...[...$this->arguments(), 'mode' => 'X']);
    }

    /**
     * The positional entry point checks the length only - see PDFHelper::assertCountryCode().
     *
     * @param array<string, string> $override
     */
    #[DataProvider('countryCodeProvider')]
    public function testCountryCodesAreValidated(array $override, string $expectedMessage): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($expectedMessage);

        PDFHelper::addQrCodeEsr(new TracingTCPDF(), ...[...$this->arguments(), ...$override]);
    }

    /**
     * @return iterable<string, array{0: array<string, string>, 1: string}>
     */
    public static function countryCodeProvider(): iterable
    {
        yield 'recipient too short' => [['recipientCountryCode' => 'C'], 'not enough recipient country code data'];
        yield 'sender too short' => [['senderCountryCode' => ''], 'not enough sender country code data'];
        yield 'recipient too long' => [['recipientCountryCode' => 'CHE'], 'recipient country code is not iso_3166_alpha2'];
        yield 'sender too long' => [['senderCountryCode' => 'CHE'], 'sender country code is not iso_3166_alpha2'];
    }

    /**
     * Unlike Address, the positional path accepts any two characters.
     */
    public function testTwoNonLetterCharactersAreAccepted(): void
    {
        $pdf = new TracingTCPDF();
        $pdf->addPage();

        PDFHelper::addQrCodeEsr($pdf, ...[...$this->arguments(), 'recipientCountryCode' => '12']);

        $this->assertNotSame([], $pdf->trace);
    }

    public function testMissingAssetIsReported(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('TCPDF asset not found: "/nowhere/schere.png"');

        PDFHelper::addQrCodeEsr(new TracingTCPDF(), ...[...$this->arguments(), 'asset_schere' => '/nowhere/schere.png']);
    }

    private function startedDocument(string $format, string $orientation): TracingTCPDF
    {
        $pdf = new TracingTCPDF($orientation, 'mm', $format);
        $pdf->addPage();
        $pdf->startTrace();

        return $pdf;
    }

    /**
     * @return array<string, mixed>
     */
    private function arguments(): array
    {
        return [
            'mode' => 'S',
            'recipientName' => 'Robert Schneider AG',
            'recipientAddress1' => null,
            'recipientAddress2' => null,
            'recipientStreet' => 'Rue du Lac',
            'recipientBuildingNumber' => '1268',
            'recipientPostalCode' => '2501',
            'recipientCity' => 'Biel',
            'recipientCountryCode' => 'CH',
            'senderName' => 'Pia Rutschmann',
            'senderAddress1' => null,
            'senderAddress2' => null,
            'senderStreet' => 'Grosse Marktgasse',
            'senderBuildingNumber' => '28',
            'senderPostalCode' => '9400',
            'senderCity' => 'Rorschach',
            'senderCountryCode' => 'CH',
            'qr_iban' => 'CH4431999123000889012',
            'iban' => 'CH5800791123000889012',
            'amount' => 199700,
            'reference' => '210000000003139471430009017',
            'subject' => 'Order from 15.06.2026',
        ];
    }
}
