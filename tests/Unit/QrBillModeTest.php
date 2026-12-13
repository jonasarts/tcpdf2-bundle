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

use Closure;
use jonasarts\Bundle\TCPDFBundle\Exception\InvalidArgumentException;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Dto\Address;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Dto\EsrPayment;
use jonasarts\Bundle\TCPDFBundle\TCPDF\PDFHelper;
use jonasarts\Bundle\TCPDFBundle\TCPDF\TCPDF;
use jonasarts\Bundle\TCPDFBundle\Tests\Support\EsrArgumentTypes;
use jonasarts\Bundle\TCPDFBundle\Tests\Support\TracingTCPDF;
use jonasarts\SwissQrBill\Exception\InvalidQrBillException;
use jonasarts\SwissQrBill\Mode;
use jonasarts\SwissQrBill\Party\AddressType;
use jonasarts\SwissQrBill\Validation\Violation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The strict QR-bill mode, the only one since 9.0 (the lenient mode of 8.x was removed).
 *
 * The bill goes to `jonasarts/swiss-qr-bill` unchanged, which checks every rule of the
 * Implementation Guidelines; a rejected bill throws the library's
 * {@see InvalidQrBillException} with the violation list, before a page is started or
 * anything is drawn.
 *
 * @phpstan-import-type EsrArguments from EsrArgumentTypes
 * @phpstan-import-type EsrArgumentsOverride from EsrArgumentTypes
 */
final class QrBillModeTest extends TestCase
{
    /**
     * One rejected bill per violation group, through every entry point, with the strict
     * mode chosen per call and per document. The group `currency` cannot be reached: the
     * bundle bills in CHF only.
     *
     * @param EsrArgumentsOverride $override
     */
    #[DataProvider('violationProvider')]
    public function testStrictModeRejectsTheBillBeforeAnythingIsDrawn(array $override, string $code): void
    {
        $arguments = [...self::arguments(), ...$override];

        foreach ($this->entryPoints() as $entryPoint => $call) {
            foreach (['per call' => true, 'per document' => false] as $selection => $perCall) {
                $case = sprintf('%s, strict %s', $entryPoint, $selection);

                // A6 landscape: the bill does not fit, so the footers would break to a new page
                $pdf = new TracingTCPDF('L', 'mm', 'A6');
                $pdf->addPage();
                if (!$perCall) {
                    $pdf->setQrBillMode(Mode::STRICT);
                }

                $pdf->startTrace();

                try {
                    $call($pdf, $arguments, $perCall ? Mode::STRICT : null);
                    $this->fail($case.' was accepted');
                } catch (InvalidQrBillException $e) {
                    $this->assertSame([$code], array_values(array_unique(array_map(static fn (Violation $violation): string => $violation->code, $e->violations))), $case.': '.$e->getMessage());
                }

                $this->assertSame(1, $pdf->getNumPages(), $case.': started a page before rejecting');
                $this->assertSame([], $pdf->trace, $case.': drew before rejecting');
            }
        }
    }

    /**
     * @return iterable<string, array{0: EsrArgumentsOverride, 1: string}>
     */
    public static function violationProvider(): iterable
    {
        yield 'charset' => [['recipientName' => "Robert Schneider AG \u{263A}"], Violation::CHARSET];
        yield 'line_break' => [['subject' => "Order from\n15.06.2026"], Violation::LINE_BREAK];
        yield 'too_long' => [['recipientCity' => str_repeat('B', 36)], Violation::TOO_LONG];
        yield 'required' => [['recipientCity' => null], Violation::REQUIRED];
        yield 'address_type' => [['mode' => 'K'], Violation::ADDRESS_TYPE];
        yield 'country' => [['recipientCountryCode' => 'XX'], Violation::COUNTRY];
        yield 'amount' => [['amount' => 0], Violation::AMOUNT];
        yield 'reference' => [['reference' => '210000000003139471430009018'], Violation::REFERENCE];
        yield 'account' => [['qr_iban' => 'CH5800791123000889012'], Violation::ACCOUNT];
    }

    /**
     * The lenient mode only checks the country code's length; the strict mode leaves it to
     * the library, so a three-letter code is one more violation in the list instead of an
     * exception of its own.
     */
    public function testStrictModeReportsAWrongCountryCodeLengthAsAViolation(): void
    {
        try {
            PDFHelper::addQrCodeEsr(new TracingTCPDF(), ...[...self::arguments(), 'recipientCountryCode' => 'CHE', 'amount' => 0, 'qrBillMode' => Mode::STRICT]);
            $this->fail('the bill was accepted');
        } catch (InvalidQrBillException $invalidQrBillException) {
            $this->assertSame(
                [['creditor.country', Violation::COUNTRY], ['amount', Violation::AMOUNT]],
                array_map(static fn (Violation $violation): array => [$violation->field, $violation->code], $invalidQrBillException->violations),
            );
        }
    }

    /**
     * The document's mode and an explicit {@see Mode::STRICT} draw the same bill.
     */
    public function testAValidBillIsDrawnTheSameWithAndWithoutAnExplicitMode(): void
    {
        foreach ($this->entryPoints() as $entryPoint => $call) {
            $byDefault = self::startedDocument();
            $call($byDefault, self::arguments(), null);

            $strict = self::startedDocument();
            $call($strict, self::arguments(), Mode::STRICT);

            $this->assertNotSame([], $strict->trace, $entryPoint);
            $this->assertSame($byDefault->trace, $strict->trace, $entryPoint);
            $this->assertSame($byDefault->getNumPages(), $strict->getNumPages(), $entryPoint);
        }
    }

    /**
     * Without a debtor the debtor group stays empty (IG 2.3, 4.1.5); 8.x in its lenient
     * default wrote the address type and the country there.
     */
    public function testWithoutADebtorTheDebtorGroupStaysEmpty(): void
    {
        $arguments = [
            ...self::arguments(),
            'senderName' => '',
            'senderStreet' => null,
            'senderBuildingNumber' => null,
            'senderPostalCode' => null,
            'senderCity' => null,
        ];

        $payload = PDFHelper::prepareQrCodeEsr(...$arguments)['bill']->qrPayload();

        $this->assertSame(array_fill(0, 7, ''), \array_slice(explode("\n", $payload), 20, 7));
    }

    public function testTheDocumentIsStrictAndStaysStrict(): void
    {
        $pdf = new TCPDF();
        $this->assertSame(Mode::STRICT, $pdf->getQrBillMode());

        $pdf->setQrBillMode(Mode::STRICT);
        $this->assertSame(Mode::STRICT, $pdf->getQrBillMode());

        try {
            $pdf->setQrBillMode(Mode::LENIENT);
            $this->fail('the lenient mode was accepted');
        } catch (InvalidArgumentException $invalidArgumentException) {
            $this->assertSame('The lenient QR-bill mode was removed in 9.0; use Mode::STRICT.', $invalidArgumentException->getMessage());
        }

        $this->assertSame(Mode::STRICT, $pdf->getQrBillMode());
    }

    /**
     * A structured bill raises no deprecation, whichever entry point draws it: the lenient
     * mode, whose deprecation `jonasarts/swiss-qr-bill` raises, is never used.
     */
    public function testDrawingABillRaisesNoDeprecation(): void
    {
        foreach ($this->entryPoints() as $entryPoint => $call) {
            $this->assertSame([], $this->deprecations(static fn () => $call(self::startedDocument(), self::arguments(), null)), $entryPoint);
        }
    }

    /**
     * The address type may be given as the library's {@see AddressType} or as its letter,
     * to the positional and to the typed entry points.
     */
    public function testTheAddressTypeMayBeGivenAsTheLibrarysEnum(): void
    {
        $byLetter = self::startedDocument();
        $byLetter->addQrCodeEsrFooter(...self::arguments());

        $byEnum = self::startedDocument();
        $byEnum->addQrCodeEsrFooter(...[...self::arguments(), 'mode' => AddressType::STRUCTURED]);

        $this->assertSame($byLetter->trace, $byEnum->trace);

        [$payment, $recipient, $sender] = self::typed(self::arguments());
        $byAddressType = self::startedDocument();
        $byAddressType->addEsrPaymentFooter($payment, $recipient, $sender);

        $this->assertSame(AddressType::STRUCTURED, $payment->mode);
        $this->assertSame($byLetter->trace, $byAddressType->trace);
    }

    /**
     * @return list<string> the E_USER_DEPRECATED messages raised while $call ran
     */
    private function deprecations(Closure $call): array
    {
        $messages = [];
        set_error_handler(static function (int $level, string $message) use (&$messages): bool {
            $messages[] = $message;

            return true;
        }, \E_USER_DEPRECATED);

        try {
            $call();
        } finally {
            restore_error_handler();
        }

        return $messages;
    }

    /**
     * @return array<string, Closure(TracingTCPDF, EsrArguments, ?Mode): void>
     */
    private function entryPoints(): array
    {
        return [
            'PDFHelper::addQrCodeEsr()' => $this->entryPoint(static fn (TracingTCPDF $pdf, array $arguments, ?Mode $mode) => PDFHelper::addQrCodeEsr($pdf, ...[...$arguments, 'qrBillMode' => $mode])),
            'TCPDF::addQrCodeEsrFooter()' => $this->entryPoint(static fn (TracingTCPDF $pdf, array $arguments, ?Mode $mode) => $pdf->addQrCodeEsrFooter(...[...$arguments, 'qrBillMode' => $mode])),
            'TCPDF::addQrCodeEsrPage()' => $this->entryPoint(static fn (TracingTCPDF $pdf, array $arguments, ?Mode $mode) => $pdf->addQrCodeEsrPage(...[...$arguments, 'qrBillMode' => $mode])),
            'PDFHelper::addEsrPayment()' => $this->entryPoint(static fn (TracingTCPDF $pdf, array $arguments, ?Mode $mode) => PDFHelper::addEsrPayment($pdf, ...[...self::typed($arguments), 'qrBillMode' => $mode])),
            'TCPDF::addEsrPaymentFooter()' => $this->entryPoint(static fn (TracingTCPDF $pdf, array $arguments, ?Mode $mode) => $pdf->addEsrPaymentFooter(...[...self::typed($arguments), 'qrBillMode' => $mode])),
            'TCPDF::addEsrPaymentPage()' => $this->entryPoint(static fn (TracingTCPDF $pdf, array $arguments, ?Mode $mode) => $pdf->addEsrPaymentPage(...[...self::typed($arguments), 'qrBillMode' => $mode])),
        ];
    }

    /**
     * Passes $call through, typed: the closures above get their EsrArguments parameter
     * type from here.
     *
     * @param Closure(TracingTCPDF, EsrArguments, ?Mode): void $call
     *
     * @return Closure(TracingTCPDF, EsrArguments, ?Mode): void
     */
    private function entryPoint(Closure $call): Closure
    {
        return $call;
    }

    /**
     * The same bill for the typed entry points.
     *
     * @param EsrArguments $a
     *
     * @return array{0: EsrPayment, 1: Address, 2: Address}
     */
    private static function typed(array $a): array
    {
        return [
            new EsrPayment(AddressType::from($a['mode']), $a['qr_iban'], $a['iban'], $a['amount'], $a['reference'], $a['subject']),
            new Address($a['recipientName'], $a['recipientAddress1'], $a['recipientAddress2'], $a['recipientStreet'], $a['recipientBuildingNumber'], $a['recipientPostalCode'], $a['recipientCity'], $a['recipientCountryCode']),
            new Address($a['senderName'], $a['senderAddress1'], $a['senderAddress2'], $a['senderStreet'], $a['senderBuildingNumber'], $a['senderPostalCode'], $a['senderCity'], $a['senderCountryCode']),
        ];
    }

    private static function startedDocument(): TracingTCPDF
    {
        $pdf = new TracingTCPDF();
        $pdf->addPage();
        $pdf->startTrace();

        return $pdf;
    }

    /**
     * A bill that is valid by the standard: the positional arguments of the entry points.
     *
     * @return EsrArguments
     */
    private static function arguments(): array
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
