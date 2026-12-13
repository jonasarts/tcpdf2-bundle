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
use jonasarts\Bundle\TCPDFBundle\TCPDF\PDFHelper;
use jonasarts\Bundle\TCPDFBundle\Tests\Support\EsrArgumentTypes;
use jonasarts\Bundle\TCPDFBundle\Tests\Support\TracingTCPDF;
use jonasarts\SwissQrBill\Exception\InvalidArgumentException as SwissQrBillInvalidArgument;
use jonasarts\SwissQrBill\Exception\InvalidQrBillException;
use jonasarts\SwissQrBill\Mode;
use jonasarts\SwissQrBill\Party\AddressType;
use jonasarts\SwissQrBill\Party\Party;
use jonasarts\SwissQrBill\Payload;
use jonasarts\SwissQrBill\QrBill;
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
     * A page of A6 landscape is 105 mm tall - the bill needs 105 mm plus clearance, so the
     * bill moves to a page of its own, in the document's format (A4).
     */
    public function testFooterStartsANewPageWhenTheBillDoesNotFit(): void
    {
        $pdf = $this->lowPageDocument();

        $pdf->addQrCodeEsrFooter(...$this->arguments());

        $this->assertSame(2, $pdf->getNumPages());
        $this->assertSame(210.0, round($pdf->getPageWidth(), 2));
    }

    /**
     * Without the break the bill would land on the A6 page, which is too narrow for it:
     * the footer rejects it instead of starting a page.
     */
    public function testFooterNeverBreaksWhenTheCallerOptsOut(): void
    {
        $pdf = $this->lowPageDocument();

        try {
            $pdf->addQrCodeEsrFooter(...[...$this->arguments(), 'use_optional_page_break' => false]);
            $this->fail('the bill was drawn on a page too narrow for it');
        } catch (InvalidArgumentException $invalidArgumentException) {
            $this->assertSame('A QR-bill needs a page 210 mm wide; this one is 148 mm wide and would cut it off.', $invalidArgumentException->getMessage());
        }

        $this->assertSame(1, $pdf->getNumPages());
        $this->assertSame([], $pdf->trace);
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
     * pages and draw the same bill - or reject it with the same message.
     */
    public function testTypedEntryPointsBehaveLikeThePositionalOnes(): void
    {
        $payment = new EsrPayment(
            mode: AddressType::STRUCTURED,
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
                    $this->assertSame(
                        $this->outcome($format, $orientation, fn (TracingTCPDF $pdf) => $pdf->addQrCodeEsrFooter(...[...$this->arguments(), 'use_optional_page_break' => $break])),
                        $this->outcome($format, $orientation, static fn (TracingTCPDF $pdf) => $pdf->addEsrPaymentFooter($payment, $recipient, $sender, $break)),
                        $case.' footer, break '.var_export($break, true),
                    );
                }

                $this->assertSame(
                    $this->outcome($format, $orientation, fn (TracingTCPDF $pdf) => $pdf->addQrCodeEsrPage(...$this->arguments())),
                    $this->outcome($format, $orientation, static fn (TracingTCPDF $pdf) => $pdf->addEsrPaymentPage($payment, $recipient, $sender)),
                    $case.' page',
                );
            }
        }
    }

    /**
     * The address type may be given as the enum as well as its letter.
     */
    public function testModeMayBeGivenAsTheEnum(): void
    {
        $byLetter = $this->startedDocument('A4', 'P');
        PDFHelper::addQrCodeEsr($byLetter, ...[...$this->arguments(), 'mode' => 'S']);

        $byEnum = $this->startedDocument('A4', 'P');
        PDFHelper::addQrCodeEsr($byEnum, ...[...$this->arguments(), 'mode' => AddressType::STRUCTURED]);

        $this->assertNotSame([], $byLetter->trace);
        $this->assertSame($byLetter->trace, $byEnum->trace);
    }

    /**
     * The combined address type K is no longer permitted by the standard: the library
     * rejects it, whether given as the enum or as its letter.
     */
    public function testTheCombinedAddressTypeIsRejected(): void
    {
        foreach (['K', AddressType::COMBINED] as $mode) {
            $pdf = $this->startedDocument('A4', 'P');

            try {
                PDFHelper::addQrCodeEsr($pdf, ...[...$this->arguments(), 'mode' => $mode]);
                $this->fail('address type K was accepted');
            } catch (InvalidQrBillException $e) {
                $this->assertStringContainsString('address_type', $e->getMessage());
            }

            $this->assertSame([], $pdf->trace);
        }
    }

    /**
     * The lenient mode of 8.x was removed in 9.0: every entry point that takes a mode, and
     * the document itself, reject it before anything is drawn.
     */
    public function testTheLenientModeIsRejected(): void
    {
        $recipient = Address::structured('Robert Schneider AG', 'Rue du Lac', '1268', '2501', 'Biel', 'CH');
        $payer = Address::structured('Pia Rutschmann', 'Grosse Marktgasse', '28', '9400', 'Rorschach', 'CH');
        $payment = new EsrPayment(AddressType::STRUCTURED, 'CH4431999123000889012', 'CH5800791123000889012', 199700, '210000000003139471430009017');
        $lenient = Mode::LENIENT;

        $calls = [
            'setQrBillMode()' => static fn (TracingTCPDF $pdf) => $pdf->setQrBillMode($lenient),
            'addQrCodeEsrFooter()' => fn (TracingTCPDF $pdf) => $pdf->addQrCodeEsrFooter(...[...$this->arguments(), 'qrBillMode' => $lenient]),
            'addQrCodeEsrPage()' => fn (TracingTCPDF $pdf) => $pdf->addQrCodeEsrPage(...[...$this->arguments(), 'qrBillMode' => $lenient]),
            'addEsrPaymentFooter()' => static fn (TracingTCPDF $pdf) => $pdf->addEsrPaymentFooter($payment, $recipient, $payer, qrBillMode: $lenient),
            'addEsrPaymentPage()' => static fn (TracingTCPDF $pdf) => $pdf->addEsrPaymentPage($payment, $recipient, $payer, $lenient),
            'PDFHelper::addQrCodeEsr()' => fn (TracingTCPDF $pdf) => PDFHelper::addQrCodeEsr($pdf, ...[...$this->arguments(), 'qrBillMode' => $lenient]),
            'PDFHelper::addEsrPayment()' => static fn (TracingTCPDF $pdf) => PDFHelper::addEsrPayment($pdf, $payment, $recipient, $payer, $lenient),
        ];

        foreach ($calls as $case => $call) {
            $pdf = $this->startedDocument('A4', 'P');

            try {
                $call($pdf);
                $this->fail($case.' accepted the lenient mode');
            } catch (InvalidArgumentException $e) {
                $this->assertSame('The lenient QR-bill mode was removed in 9.0; use Mode::STRICT.', $e->getMessage(), $case);
            }

            $this->assertSame(1, $pdf->getNumPages(), $case.': started a page before rejecting');
            $this->assertSame([], $pdf->trace, $case.': drew before rejecting');
            $this->assertSame(Mode::STRICT, $pdf->getQrBillMode(), $case);
        }
    }

    /**
     * A page narrower than the bill's 210 mm (A5 portrait, A6) would cut it off: every
     * entry point rejects it before a page is started or anything is drawn.
     */
    public function testABillOnAPageTooNarrowIsRejected(): void
    {
        $recipient = Address::structured('Robert Schneider AG', 'Rue du Lac', '1268', '2501', 'Biel', 'CH');
        $payer = Address::structured('Pia Rutschmann', 'Grosse Marktgasse', '28', '9400', 'Rorschach', 'CH');
        $payment = new EsrPayment(AddressType::STRUCTURED, 'CH4431999123000889012', 'CH5800791123000889012', 199700, '210000000003139471430009017');

        $calls = [
            'addQrCodeEsrFooter()' => fn (TracingTCPDF $pdf) => $pdf->addQrCodeEsrFooter(...$this->arguments()),
            'addQrCodeEsrPage()' => fn (TracingTCPDF $pdf) => $pdf->addQrCodeEsrPage(...$this->arguments()),
            'addEsrPaymentFooter()' => static fn (TracingTCPDF $pdf) => $pdf->addEsrPaymentFooter($payment, $recipient, $payer),
            'addEsrPaymentPage()' => static fn (TracingTCPDF $pdf) => $pdf->addEsrPaymentPage($payment, $recipient, $payer),
            'PDFHelper::addQrCodeEsr()' => fn (TracingTCPDF $pdf) => PDFHelper::addQrCodeEsr($pdf, ...$this->arguments()),
            'PDFHelper::addEsrPayment()' => static fn (TracingTCPDF $pdf) => PDFHelper::addEsrPayment($pdf, $payment, $recipient, $payer),
        ];

        foreach (['A5 P' => ['A5', 'P', 148.0], 'A6 P' => ['A6', 'P', 105.0], 'A6 L' => ['A6', 'L', 148.0]] as $page => [$format, $orientation, $width]) {
            foreach ($calls as $name => $call) {
                $case = $name.' on '.$page;
                $pdf = $this->startedDocument($format, $orientation);

                try {
                    $call($pdf);
                    $this->fail($case.' drew the bill');
                } catch (InvalidArgumentException $e) {
                    $this->assertSame(sprintf('A QR-bill needs a page 210 mm wide; this one is %s mm wide and would cut it off.', $width), $e->getMessage(), $case);
                }

                $this->assertSame(1, $pdf->getNumPages(), $case.': started a page before rejecting');
                $this->assertSame([], $pdf->trace, $case.': drew before rejecting');
            }
        }
    }

    /**
     * A bill the entry points reject leaves the document exactly as it was: no page
     * started, nothing drawn - whatever the reason, and whether the method starts a page
     * of its own (the page variants), may break to one (the footers, on a page the bill
     * does not fit) or draws on the current page (the static helpers).
     *
     * The typed variants get the address type, country codes and amount checked by their
     * value objects already; what is left to reject there is an asset. An asset is rejected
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
            'recipient country code too long' => [['recipientCountryCode' => 'CHE'], InvalidQrBillException::class, 'The QR-bill breaks 1 rule(s): creditor.country [country] "CHE"'],
            'sender country code too short' => [['senderCountryCode' => 'C'], InvalidQrBillException::class, 'The QR-bill breaks 1 rule(s): debtor.country [country] "C"'],
            'negative amount' => [['amount' => -1], InvalidQrBillException::class, 'The QR-bill breaks 1 rule(s): amount [amount] The amount must not be negative'],
        ];
        foreach ($assetRejections as $reason => [$schere, $kreuz, $message]) {
            $positionalRejections[$reason] = [array_filter(['asset_schere' => $schere, 'asset_kreuz' => $kreuz]), InvalidArgumentException::class, $message];
        }

        $recipient = Address::structured('Robert Schneider AG', 'Rue du Lac', '1268', '2501', 'Biel', 'CH');
        $payer = Address::structured('Pia Rutschmann', 'Grosse Marktgasse', '28', '9400', 'Rorschach', 'CH');
        $payment = static fn (?string $assetSchere, ?string $assetKreuz): EsrPayment => new EsrPayment(
            mode: AddressType::STRUCTURED,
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
            // an A6 landscape page: the bill does not fit, so the footers would break to a new
            // page; the truncated image lies in an allowed path, so the engine itself rejects it
            $pdf = $this->lowPageDocument([$allowed]);

            try {
                $call($pdf);
                $this->fail($case.' was accepted');
            } catch (InvalidArgumentException|SwissQrBillInvalidArgument|InvalidQrBillException $e) {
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
     * The library checks the country codes: two upper-case letters, officially assigned
     * (Implementation Guidelines 2.3, 4.2.2, element Ctry).
     *
     * @param EsrArgumentsOverride $override
     */
    #[DataProvider('countryCodeProvider')]
    public function testCountryCodesAreValidated(array $override, string $expectedMessage): void
    {
        $this->expectException(InvalidQrBillException::class);
        $this->expectExceptionMessage($expectedMessage);

        PDFHelper::addQrCodeEsr(new TracingTCPDF(), ...[...$this->arguments(), ...$override]);
    }

    /**
     * @return iterable<string, array{0: EsrArgumentsOverride, 1: string}>
     */
    public static function countryCodeProvider(): iterable
    {
        yield 'recipient too short' => [['recipientCountryCode' => 'C'], 'creditor.country [country] "C"'];
        yield 'sender empty' => [['senderCountryCode' => ''], 'debtor.country [required]'];
        yield 'recipient too long' => [['recipientCountryCode' => 'CHE'], 'creditor.country [country] "CHE"'];
        yield 'sender too long' => [['senderCountryCode' => 'CHE'], 'debtor.country [country] "CHE"'];
        yield 'two digits' => [['recipientCountryCode' => '12'], 'creditor.country [country] "12"'];
        yield 'not assigned' => [['senderCountryCode' => 'XX'], 'debtor.country [country] "XX"'];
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
     * @param list<int>        $amounts
     * @param non-empty-string $message
     */
    #[DataProvider('rejectedAmountProvider')]
    public function testEveryEntryPointRejectsAnAmountOutsideTheRange(array $amounts, string $message): void
    {
        // on an A6 landscape page the bill does not fit, so the footer's optional page break
        // would fire - the amount has to be checked before it
        foreach (['A4 page' => false, 'A6 landscape page' => true] as $page => $low) {
            foreach ($this->amountEntryPoints() as $name => $call) {
                foreach ($amounts as $amount) {
                    $case = sprintf('%s on an %s', $name, $page);
                    $pdf = $low ? $this->lowPageDocument() : $this->startedDocument('A4', 'P');

                    try {
                        $call($pdf, $amount);
                        $this->fail(sprintf('%s accepted the amount %d', $case, $amount));
                    } catch (SwissQrBillInvalidArgument|InvalidQrBillException $e) {
                        // the drawing entry points report it among the bill's violations,
                        // the value objects and the payload builder on their own
                        $this->assertStringEndsWith(sprintf($message, $amount), $e->getMessage(), $case);
                    }

                    $this->assertSame([], $pdf->trace, $case.': drew before rejecting');
                    $this->assertSame(1, $pdf->getNumPages(), $case.': started a page before rejecting');
                }
            }
        }
    }

    /**
     * @return iterable<string, array{0: list<int>, 1: non-empty-string}>
     */
    public static function rejectedAmountProvider(): iterable
    {
        yield 'negative' => [[-1, -199700, \PHP_INT_MIN], 'amount must not be negative, got %d centimes.'];
        yield 'above 999 999 999.99' => [[99_999_999_999 + 1, 100_000_000_000_00, \PHP_INT_MAX], 'amount must not exceed 999999999.99, got %d centimes.'];
    }

    /**
     * No amount (an open bill), one centime and the maximum are accepted by every entry
     * point.
     */
    public function testEveryEntryPointAcceptsTheRange(): void
    {
        $entryPoints = $this->amountEntryPoints();
        $amounts = [null, 1, 99_999_999_999];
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
     * An open bill has no amount: 0 is no longer read as "no amount" since 9.0, the entry
     * points that draw a bill reject it (Implementation Guidelines 2.3, 4.2.2, element Amt).
     */
    public function testZeroIsNoLongerAnOpenAmount(): void
    {
        $recipient = Address::structured('Robert Schneider AG', 'Rue du Lac', '1268', '2501', 'Biel', 'CH');
        $payer = Address::structured('Pia Rutschmann', 'Grosse Marktgasse', '28', '9400', 'Rorschach', 'CH');
        $payment = new EsrPayment(AddressType::STRUCTURED, 'CH4431999123000889012', 'CH5800791123000889012', 0, '210000000003139471430009017');

        $calls = [
            'addQrCodeEsrFooter()' => fn (TracingTCPDF $pdf) => $pdf->addQrCodeEsrFooter(...[...$this->arguments(), 'amount' => 0]),
            'addQrCodeEsrPage()' => fn (TracingTCPDF $pdf) => $pdf->addQrCodeEsrPage(...[...$this->arguments(), 'amount' => 0]),
            'addEsrPaymentFooter()' => static fn (TracingTCPDF $pdf) => $pdf->addEsrPaymentFooter($payment, $recipient, $payer),
            'addEsrPaymentPage()' => static fn (TracingTCPDF $pdf) => $pdf->addEsrPaymentPage($payment, $recipient, $payer),
            'PDFHelper::addQrCodeEsr()' => fn (TracingTCPDF $pdf) => PDFHelper::addQrCodeEsr($pdf, ...[...$this->arguments(), 'amount' => 0]),
            'PDFHelper::addEsrPayment()' => static fn (TracingTCPDF $pdf) => PDFHelper::addEsrPayment($pdf, $payment, $recipient, $payer),
        ];

        foreach ($calls as $case => $call) {
            $pdf = $this->startedDocument('A4', 'P');

            try {
                $call($pdf);
                $this->fail($case.' accepted the amount 0');
            } catch (InvalidQrBillException $e) {
                $this->assertStringContainsString('use null for an open amount, not 0', $e->getMessage(), $case);
            }

            $this->assertSame([], $pdf->trace, $case.': drew before rejecting');
        }
    }

    /**
     * The maximum is encoded and printed exactly: centimes are divided into francs as a
     * float, which is exact for every amount the range allows.
     */
    public function testTheMaximumAmountIsEncodedAndPrintedExactly(): void
    {
        $party = new Party(name: 'Robert Schneider AG', street: 'Rue du Lac', buildingNumber: '1268', postalCode: '2501', city: 'Biel', countryCode: 'CH');
        $bill = QrBill::create(AddressType::STRUCTURED, $party, $party, 'CH4431999123000889012', 'CH5800791123000889012', 99_999_999_999, '210000000003139471430009017', '', Mode::STRICT);

        // printed with the thousands separator, encoded without
        $this->assertSame('999 999 999.99', $bill->amountPrinted);
        $this->assertSame('999999999.99', explode("\n", $bill->qrPayload())[18]);
    }

    /**
     * @return array<string, callable(TracingTCPDF, ?int): mixed>
     */
    private function amountEntryPoints(): array
    {
        $party = new Party(name: 'Robert Schneider AG', street: 'Rue du Lac', buildingNumber: '1268', postalCode: '2501', city: 'Biel', countryCode: 'CH');
        $recipient = Address::structured('Robert Schneider AG', 'Rue du Lac', '1268', '2501', 'Biel', 'CH');
        $payer = Address::structured('Pia Rutschmann', 'Grosse Marktgasse', '28', '9400', 'Rorschach', 'CH');

        return [
            'PDFHelper::addQrCodeEsr()' => fn (TracingTCPDF $pdf, ?int $amount) => PDFHelper::addQrCodeEsr($pdf, ...[...$this->arguments(), 'amount' => $amount]),
            'TCPDF::addQrCodeEsrFooter()' => fn (TracingTCPDF $pdf, ?int $amount) => $pdf->addQrCodeEsrFooter(...[...$this->arguments(), 'amount' => $amount]),
            'TCPDF::addQrCodeEsrPage()' => fn (TracingTCPDF $pdf, ?int $amount) => $pdf->addQrCodeEsrPage(...[...$this->arguments(), 'amount' => $amount]),
            // the typed entry points take an EsrPayment, which checks the amount when it is
            // built - before addEsrPaymentFooter() / addEsrPaymentPage() ever run
            'EsrPayment::__construct()' => static fn (TracingTCPDF $pdf, ?int $amount) => $pdf->addEsrPaymentFooter(new EsrPayment(AddressType::STRUCTURED, 'CH4431999123000889012', 'CH5800791123000889012', $amount, '210000000003139471430009017'), $recipient, $payer),
            'PDFHelper::getQrDataS()' => static fn (TracingTCPDF $pdf, ?int $amount) => PDFHelper::getQrDataS('CH4431999123000889012', 'R', 'S', '1', '2501', 'Biel', 'CH', $amount, 'P', 'S', '2', '9400', 'City', 'CH', '210000000003139471430009017', ''),
            'Payload::build()' => static fn (TracingTCPDF $pdf, ?int $amount) => Payload::build(AddressType::STRUCTURED, 'CH4431999123000889012', $party, $party, $amount, '210000000003139471430009017', ''),
        ];
    }

    /**
     * An A4 document whose current page is A6 landscape: too low for the bill, which needs
     * 105 mm plus clearance, and too narrow.
     *
     * @param list<string> $extraAllowedPaths
     */
    private function lowPageDocument(array $extraAllowedPaths = []): TracingTCPDF
    {
        $pdf = new TracingTCPDF('P', 'mm', 'A4', $extraAllowedPaths);
        $pdf->addPage(['format' => 'A6', 'orientation' => 'L']);
        $pdf->startTrace();

        return $pdf;
    }

    /**
     * What a call does to a fresh document: the pages and the trace, or the rejection.
     *
     * @param callable(TracingTCPDF): mixed $call
     *
     * @return array{pages: int, trace: list<string>, error: ?string}
     */
    private function outcome(string $format, string $orientation, callable $call): array
    {
        $pdf = $this->startedDocument($format, $orientation);

        try {
            $call($pdf);
        } catch (InvalidArgumentException $invalidArgumentException) {
            return ['pages' => $pdf->getNumPages(), 'trace' => $pdf->trace, 'error' => $invalidArgumentException->getMessage()];
        }

        return ['pages' => $pdf->getNumPages(), 'trace' => $pdf->trace, 'error' => null];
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
