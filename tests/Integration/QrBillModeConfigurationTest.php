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

namespace jonasarts\Bundle\TCPDFBundle\Tests\Integration;

use jonasarts\Bundle\TCPDFBundle\TCPDF\Dto\Address;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Dto\EsrPayment;
use jonasarts\Bundle\TCPDFBundle\TCPDF\TCPDF;
use jonasarts\Bundle\TCPDFBundle\Tests\Support\QrBillModeTestKernel;
use jonasarts\SwissQrBill\AddressType;
use jonasarts\SwissQrBill\Exception\InvalidQrBill;
use jonasarts\SwissQrBill\Mode;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;

/**
 * The bundle option `tcpdf.qr_bill.mode` reaches the public TCPDF service, and a PDF with
 * a QR-bill is rendered through that service in either mode.
 *
 * Rendering in the booted kernel matters for the lenient default: it raises the silenced
 * deprecation of `jonasarts/swiss-qr-bill` while FrameworkBundle's error handler is
 * installed, and the suite fails on deprecations.
 */
final class QrBillModeConfigurationTest extends KernelTestCase
{
    #[Override]
    protected static function getKernelClass(): string
    {
        return QrBillModeTestKernel::class;
    }

    /**
     * Instantiating the TCPDF service registers a global exception handler it never
     * restores; drop it so PHPUnit does not flag the test as risky (see TCPDFBundleTest).
     */
    #[Override]
    protected function tearDown(): void
    {
        restore_exception_handler();

        parent::tearDown();
    }

    #[DataProvider('modeProvider')]
    public function testTheConfiguredModeReachesTheService(string $environment, Mode $expected): void
    {
        self::bootKernel(['environment' => $environment]);

        $this->assertSame($expected, $this->service()->getQrBillMode());
    }

    /**
     * @return iterable<string, array{0: string, 1: Mode}>
     */
    public static function modeProvider(): iterable
    {
        yield 'not configured: lenient' => ['test', Mode::LENIENT];
        yield 'lenient' => ['lenient', Mode::LENIENT];
        yield 'strict' => ['strict', Mode::STRICT];
    }

    public function testAnUnknownModeIsRejected(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('"lax" is not allowed for path "tcpdf.qr_bill.mode"');

        self::bootKernel(['environment' => 'lax']);
    }

    /**
     * @param 'lenient'|'strict' $environment
     */
    #[DataProvider('renderingProvider')]
    public function testTheServiceRendersAPdfWithAQrBill(string $environment): void
    {
        self::bootKernel(['environment' => $environment]);

        $pdf = $this->service();
        $pdf->addPage();
        $pdf->addEsrPaymentFooter(...$this->bill(199700));

        $this->assertStringStartsWith('%PDF-', $pdf->getOutPDFString());
        $this->assertSame(1, $pdf->getNumPages());
    }

    /**
     * @return iterable<string, array{0: string}>
     */
    public static function renderingProvider(): iterable
    {
        yield 'lenient (default)' => ['test'];
        yield 'strict' => ['strict'];
    }

    public function testTheStrictServiceRejectsAnInvalidBill(): void
    {
        self::bootKernel(['environment' => 'strict']);

        $pdf = $this->service();
        $pdf->addPage();

        try {
            // amount 0: an open bill in lenient mode, rejected in strict mode
            $pdf->addEsrPaymentPage(...$this->bill(0));
            $this->fail('the strict service accepted the bill');
        } catch (InvalidQrBill $invalidQrBill) {
            $this->assertSame('amount', $invalidQrBill->violations[0]->code);
        }

        $this->assertSame(1, $pdf->getNumPages());
    }

    /**
     * The public service, from the real container (CLAUDE.md).
     */
    private function service(): TCPDF
    {
        $pdf = self::$kernel?->getContainer()->get(TCPDF::class);
        $this->assertInstanceOf(TCPDF::class, $pdf);

        return $pdf;
    }

    /**
     * @return array{0: EsrPayment, 1: Address, 2: Address}
     */
    private function bill(int $amount): array
    {
        return [
            new EsrPayment(AddressType::STRUCTURED, 'CH4431999123000889012', 'CH5800791123000889012', $amount, '210000000003139471430009017', 'Order from 15.06.2026'),
            Address::structured('Robert Schneider AG', 'Rue du Lac', '1268', '2501', 'Biel', 'CH'),
            Address::structured('Pia Rutschmann', 'Grosse Marktgasse', '28', '9400', 'Rorschach', 'CH'),
        ];
    }
}
