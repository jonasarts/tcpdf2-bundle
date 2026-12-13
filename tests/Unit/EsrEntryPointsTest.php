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

namespace jonasarts\Bundle\TCPDFBundle\Tests\Unit;

use jonasarts\Bundle\TCPDFBundle\Exception\InvalidArgumentException;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Dto\Address;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Dto\EsrPayment;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Enum\EsrMode;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Esr\EsrBill;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Esr\EsrParty;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Esr\QrPayload;
use jonasarts\Bundle\TCPDFBundle\TCPDF\PDFHelper;
use jonasarts\Bundle\TCPDFBundle\Tests\Support\EsrArgumentTypes;
use jonasarts\Bundle\TCPDFBundle\Tests\Support\TracingTCPDF;
use jonasarts\SwissQrBill\Exception\InvalidArgumentException as SwissQrBillInvalidArgument;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Throwable;

/**
 * The page-break behaviour and the validation contracts of the QR-bill entry points.
 *
 * Drawing itself is stubbed here - what is under test is when a page is started and which
 * input is rejected, not where anything lands.
 *
 * @phpstan-import-type EsrArguments from EsrArgumentTypes
 * @phpstan-import-type EsrArgumentsOverride from EsrArgumentTypes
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

    /**
     * A bill the entry points reject leaves the document exactly as it was: no page
     * started, nothing drawn - whatever the reason, and whether the method starts a page
     * of its own (the page variants), may break to one (the footers, on a page the bill
     * does not fit) or draws on the current page (the static helpers).
     *
     * The typed variants get mode, country codes and amount checked by their value
     * objects already; what is left to reject there is an asset. An asset is rejected
     * when the document could not draw it: missing, not an image, outside the document's
     * allowed paths, or an image the engine cannot import.
     */
    public function testARejectedBillLeavesTheDocumentAsItWas(): void
    {
        $allowed = \dirname(__DIR__).'/fixtures/allowed';
        $notAllowed = \dirname(__DIR__).'/fixtures/not-allowed/ch-kreuz.png';
        $truncated = $allowed.'/truncated.png';
        $text = $allowed.'/not-an-image.txt';
        $cannotBeDrawn = static fn (string $path, string $reason): string => sprintf('TCPDF asset cannot be drawn: "%s" (%s', $path, $reason);

        // reason => [scissors path, cross path, expected message prefix]
        $assetRejections = [
            'missing scissors asset' => ['/nowhere/schere.png', null, 'TCPDF asset not found: "/nowhere/schere.png"'],
            'missing cross asset' => [null, '/nowhere/ch-kreuz.png', 'TCPDF asset not found: "/nowhere/ch-kreuz.png"'],
            'scissors asset is not an image' => [$text, null, $cannotBeDrawn($text, 'Invalid image format')],
            'cross asset is not an image' => [null, $text, $cannotBeDrawn($text, 'Invalid image format')],
            'scissors asset outside the allowed paths' => [$notAllowed, null, $cannotBeDrawn($notAllowed, 'Unable to read image file')],
            'cross asset outside the allowed paths' => [null, $notAllowed, $cannotBeDrawn($notAllowed, 'Unable to read image file')],
            'scissors asset the engine cannot import' => [$truncated, null, $cannotBeDrawn($truncated, 'Invalid PNG image')],
            'cross asset the engine cannot import' => [null, $truncated, $cannotBeDrawn($truncated, 'Invalid PNG image')],
        ];

        // reason => [positional override, expected exception, expected message prefix]
        $positionalRejections = [
            'invalid mode' => [['mode' => 'X'], InvalidArgumentException::class, 'Invalid ESR mode "X"'],
            'recipient country code too long' => [['recipientCountryCode' => 'CHE'], InvalidArgumentException::class, 'recipient country code is not iso_3166_alpha2'],
            'sender country code too short' => [['senderCountryCode' => 'C'], InvalidArgumentException::class, 'not enough sender country code data'],
            'negative amount' => [['amount' => -1], SwissQrBillInvalidArgument::class, 'The QR-bill amount must not be negative'],
        ];
        foreach ($assetRejections as $reason => [$schere, $kreuz, $message]) {
            $positionalRejections[$reason] = [array_filter(['asset_schere' => $schere, 'asset_kreuz' => $kreuz]), InvalidArgumentException::class, $message];
        }

        $recipient = Address::structured('Robert Schneider AG', 'Rue du Lac', '1268', '2501', 'Biel', 'CH');
        $payer = Address::structured('Pia Rutschmann', 'Grosse Marktgasse', '28', '9400', 'Rorschach', 'CH');
        $payment = static fn (?string $assetSchere, ?string $assetKreuz): EsrPayment => new EsrPayment(
            mode: EsrMode::MODE_S,
            qrIban: 'CH4431999123000889012',
            iban: 'CH5800791123000889012',
            amount: 199700,
            reference: '210000000003139471430009017',
            assetSchere: $assetSchere,
            assetKreuz: $assetKreuz,
        );

        // case => [call, expected exception, expected message prefix]
        $cases = [];
        foreach ($positionalRejections as $reason => [$override, $exception, $message]) {
            $arguments = [...$this->arguments(), ...$override];
            $cases['addQrCodeEsrFooter(), '.$reason] = [static fn (TracingTCPDF $pdf) => $pdf->addQrCodeEsrFooter(...$arguments), $exception, $message];
            $cases['addQrCodeEsrPage(), '.$reason] = [static fn (TracingTCPDF $pdf) => $pdf->addQrCodeEsrPage(...$arguments), $exception, $message];
            $cases['PDFHelper::addQrCodeEsr(), '.$reason] = [static fn (TracingTCPDF $pdf) => PDFHelper::addQrCodeEsr($pdf, ...$arguments), $exception, $message];
        }

        foreach ($assetRejections as $reason => [$schere, $kreuz, $message]) {
            $cases['addEsrPaymentFooter(), '.$reason] = [static fn (TracingTCPDF $pdf) => $pdf->addEsrPaymentFooter($payment($schere, $kreuz), $recipient, $payer), InvalidArgumentException::class, $message];
            $cases['addEsrPaymentPage(), '.$reason] = [static fn (TracingTCPDF $pdf) => $pdf->addEsrPaymentPage($payment($schere, $kreuz), $recipient, $payer), InvalidArgumentException::class, $message];
            $cases['PDFHelper::addEsrPayment(), '.$reason] = [static fn (TracingTCPDF $pdf) => PDFHelper::addEsrPayment($pdf, $payment($schere, $kreuz), $recipient, $payer), InvalidArgumentException::class, $message];
        }

        foreach ($cases as $case => [$call, $exception, $message]) {
            // A6 landscape: the bill does not fit, so the footers would break to a new page;
            // the truncated image lies in an allowed path, so the engine itself rejects it
            $pdf = new TracingTCPDF('L', 'mm', 'A6', [$allowed]);
            $pdf->addPage();
            $pdf->startTrace();

            try {
                $call($pdf);
                $this->fail($case.' was accepted');
            } catch (InvalidArgumentException|SwissQrBillInvalidArgument $e) {
                $this->assertSame($exception, $e::class, $case);
                $this->assertStringStartsWith($message, $e->getMessage(), $case);
            }

            $this->assertSame(1, $pdf->getNumPages(), $case.': started a page before rejecting');
            $this->assertSame([], $pdf->trace, $case.': drew before rejecting');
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
     * @param EsrArgumentsOverride $override
     */
    #[DataProvider('countryCodeProvider')]
    public function testCountryCodesAreValidated(array $override, string $expectedMessage): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($expectedMessage);

        PDFHelper::addQrCodeEsr(new TracingTCPDF(), ...[...$this->arguments(), ...$override]);
    }

    /**
     * @return iterable<string, array{0: EsrArgumentsOverride, 1: string}>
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

    /**
     * An amount the QR-bill cannot carry is rejected by every entry point that takes one,
     * before anything is drawn or a page is started: the QR-bill allows 0.01 to
     * 999 999 999.99 or no amount (Implementation Guidelines 2.3, 4.2.2, element Amt). A
     * negative amount used to be encoded as "-1.00" while the payment part showed an empty
     * amount field; a too large one was encoded and printed as it was.
     *
     * @param list<int> $amounts
     */
    #[DataProvider('rejectedAmountProvider')]
    public function testEveryEntryPointRejectsAnAmountOutsideTheRange(array $amounts, string $message): void
    {
        // on A6 landscape the bill does not fit, so the footer's optional page break would
        // fire - the amount has to be checked before it
        foreach ([['P', 'A4'], ['L', 'A6']] as [$orientation, $format]) {
            foreach ($this->amountEntryPoints() as $name => $call) {
                foreach ($amounts as $amount) {
                    $case = sprintf('%s on %s %s', $name, $format, $orientation);
                    $pdf = new TracingTCPDF($orientation, 'mm', $format);
                    $pdf->addPage();
                    $pdf->startTrace();

                    try {
                        $call($pdf, $amount);
                        $this->fail(sprintf('%s accepted the amount %d', $case, $amount));
                    } catch (SwissQrBillInvalidArgument $e) {
                        $this->assertSame(sprintf($message, $amount), $e->getMessage(), $case);
                    }

                    $this->assertSame([], $pdf->trace, $case.': drew before rejecting');
                    $this->assertSame(1, $pdf->getNumPages(), $case.': started a page before rejecting');
                }
            }
        }
    }

    /**
     * @return iterable<string, array{0: list<int>, 1: string}>
     */
    public static function rejectedAmountProvider(): iterable
    {
        yield 'negative' => [[-1, -199700, \PHP_INT_MIN], 'The QR-bill amount must not be negative, got %d centimes.'];
        yield 'above 999 999 999.99' => [[99_999_999_999 + 1, 100_000_000_000_00, \PHP_INT_MAX], 'The QR-bill amount must not exceed 999999999.99, got %d centimes.'];
    }

    /**
     * Zero keeps its meaning of "no amount" (an open bill); one centime and the maximum
     * are accepted by every entry point.
     */
    public function testEveryEntryPointAcceptsTheRange(): void
    {
        $entryPoints = $this->amountEntryPoints();
        $amounts = [null, 0, 1, 99_999_999_999];
        $accepted = 0;

        foreach ($entryPoints as $name => $call) {
            foreach ($amounts as $amount) {
                $pdf = new TracingTCPDF();
                $pdf->addPage();

                try {
                    $call($pdf, $amount);
                } catch (Throwable $e) {
                    $this->fail(sprintf('%s rejected the amount %s: %s', $name, var_export($amount, true), $e->getMessage()));
                }

                ++$accepted;
            }
        }

        $this->assertSame(\count($entryPoints) * \count($amounts), $accepted);
    }

    /**
     * The maximum is encoded and printed exactly: centimes are divided into francs as a
     * float, which is exact for every amount the range allows.
     */
    public function testTheMaximumAmountIsEncodedAndPrintedExactly(): void
    {
        $party = new EsrParty(name: 'Robert Schneider AG', street: 'Rue du Lac', buildingNumber: '1268', postalCode: '2501', city: 'Biel', countryCode: 'CH');
        $bill = EsrBill::create(EsrMode::MODE_S, $party, $party, 'CH4431999123000889012', 'CH5800791123000889012', 99_999_999_999, '210000000003139471430009017', '');

        // printed with the thousands separator, encoded without (see EsrBillTest)
        $this->assertSame('999 999 999.99', $bill->amountPrinted);
        $this->assertSame('999999999.99', explode("\n", $bill->qrPayload())[18]);
    }

    /**
     * @return array<string, callable(TracingTCPDF, ?int): mixed>
     */
    private function amountEntryPoints(): array
    {
        $party = new EsrParty(name: 'Robert Schneider AG', street: 'Rue du Lac', buildingNumber: '1268', postalCode: '2501', city: 'Biel', countryCode: 'CH');
        $recipient = Address::structured('Robert Schneider AG', 'Rue du Lac', '1268', '2501', 'Biel', 'CH');
        $payer = Address::structured('Pia Rutschmann', 'Grosse Marktgasse', '28', '9400', 'Rorschach', 'CH');

        return [
            'PDFHelper::addQrCodeEsr()' => fn (TracingTCPDF $pdf, ?int $amount) => PDFHelper::addQrCodeEsr($pdf, ...[...$this->arguments(), 'amount' => $amount]),
            'TCPDF::addQrCodeEsrFooter()' => fn (TracingTCPDF $pdf, ?int $amount) => $pdf->addQrCodeEsrFooter(...[...$this->arguments(), 'amount' => $amount]),
            'TCPDF::addQrCodeEsrPage()' => fn (TracingTCPDF $pdf, ?int $amount) => $pdf->addQrCodeEsrPage(...[...$this->arguments(), 'amount' => $amount]),
            // the typed entry points take an EsrPayment, which checks the amount when it is
            // built - before addEsrPaymentFooter() / addEsrPaymentPage() ever run
            'EsrPayment::__construct()' => static fn (TracingTCPDF $pdf, ?int $amount) => $pdf->addEsrPaymentFooter(new EsrPayment(EsrMode::MODE_S, 'CH4431999123000889012', 'CH5800791123000889012', $amount, '210000000003139471430009017'), $recipient, $payer),
            'PDFHelper::getQrDataS()' => static fn (TracingTCPDF $pdf, ?int $amount) => PDFHelper::getQrDataS('CH4431999123000889012', 'R', 'S', '1', '2501', 'Biel', 'CH', $amount, 'P', 'S', '2', '9400', 'City', 'CH', '210000000003139471430009017', ''),
            'QrPayload::build()' => static fn (TracingTCPDF $pdf, ?int $amount) => QrPayload::build(EsrMode::MODE_S, 'CH4431999123000889012', $party, $party, $amount, '210000000003139471430009017', ''),
            'EsrBill::create()' => static fn (TracingTCPDF $pdf, ?int $amount) => EsrBill::create(EsrMode::MODE_S, $party, $party, 'CH4431999123000889012', 'CH5800791123000889012', $amount, '210000000003139471430009017', ''),
        ];
    }

    private function startedDocument(string $format, string $orientation): TracingTCPDF
    {
        $pdf = new TracingTCPDF($orientation, 'mm', $format);
        $pdf->addPage();
        $pdf->startTrace();

        return $pdf;
    }

    /**
     * @return EsrArguments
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
