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

use jonasarts\Bundle\TCPDFBundle\TCPDF\Dto\Address;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Dto\EsrPayment;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Enum\EsrMode;
use jonasarts\Bundle\TCPDFBundle\TCPDF\PDFHelper;
use jonasarts\Bundle\TCPDFBundle\Tests\Support\EsrArgumentTypes;
use jonasarts\Bundle\TCPDFBundle\Tests\Support\TracingTCPDF;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Golden-file regression on the Swiss QR-bill layout.
 *
 * Every millimetre of the bill is a contract with the QR-bill standard. This test freezes
 * the complete, ordered sequence of drawing calls, so the rendering can be restructured
 * with a diff to review rather than a PDF to eyeball.
 *
 * The five scenarios between them exercise every branch: both address modes, both amount
 * states (printed vs. corner-marked box), reference present vs. absent (which also
 * switches the QR-IBAN for the plain IBAN), a named vs. an empty payer, and a payer named
 * but without an address.
 *
 * Regenerating after an intentional layout change:
 *
 *     UPDATE_ESR_GOLDEN=1 vendor/bin/phpunit --testsuite unit --filter EsrLayoutTest
 *
 * then review the resulting diff. Never run it to "make the test pass".
 *
 * @phpstan-import-type EsrArguments from EsrArgumentTypes
 */
final class EsrLayoutTest extends TestCase
{
    private const string FIXTURE_DIR = __DIR__.'/../fixtures';

    /**
     * @return iterable<string, array{0: string, 1: EsrArguments}>
     */
    public static function scenarioProvider(): iterable
    {
        // structured address, amount, reference and payer - the fully populated bill
        yield 'structured' => ['esr_layout_s_full', [
            'mode' => 'S',
            'recipientName' => 'Robert Schneider AG',
            'recipientAddress1' => null,
            'recipientAddress2' => null,
            'recipientStreet' => 'Rue du Lac',
            'recipientBuildingNumber' => '1268',
            'recipientPostalCode' => '2501',
            'recipientCity' => 'Biel',
            'recipientCountryCode' => 'CH',
            'senderName' => 'Pia-Maria Rutschmann-Schnyder',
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
        ]];

        // combined address lines - same bill, mode K
        yield 'combined' => ['esr_layout_k_full', [
            'mode' => 'K',
            'recipientName' => 'Robert Schneider AG',
            'recipientAddress1' => 'Rue du Lac 1268',
            'recipientAddress2' => '2501 Biel',
            'recipientStreet' => null,
            'recipientBuildingNumber' => null,
            'recipientPostalCode' => null,
            'recipientCity' => null,
            'recipientCountryCode' => 'CH',
            'senderName' => 'Pia-Maria Rutschmann-Schnyder',
            'senderAddress1' => 'Grosse Marktgasse 28',
            'senderAddress2' => '9400 Rorschach',
            'senderStreet' => null,
            'senderBuildingNumber' => null,
            'senderPostalCode' => null,
            'senderCity' => null,
            'senderCountryCode' => 'CH',
            'qr_iban' => 'CH4431999123000889012',
            'iban' => 'CH5800791123000889012',
            'amount' => 199700,
            'reference' => '210000000003139471430009017',
            'subject' => 'Order from 15.06.2026',
        ]];

        // open bill: no amount, no reference, no payer - every "else" branch, plus a
        // recipient name carrying characters that must survive into the printed lines
        yield 'open' => ['esr_layout_s_open', [
            'mode' => 'S',
            'recipientName' => 'Robert Schneider AG & Co.',
            'recipientAddress1' => null,
            'recipientAddress2' => null,
            'recipientStreet' => 'Rue du Lac',
            'recipientBuildingNumber' => '1268',
            'recipientPostalCode' => '2501',
            'recipientCity' => 'Biel',
            'recipientCountryCode' => 'CH',
            'senderName' => '',
            'senderAddress1' => null,
            'senderAddress2' => null,
            'senderStreet' => null,
            'senderBuildingNumber' => null,
            'senderPostalCode' => null,
            'senderCity' => null,
            'senderCountryCode' => 'CH',
            'qr_iban' => 'CH4431999123000889012',
            'iban' => 'CH5800791123000889012',
            'amount' => null,
            'reference' => null,
            'subject' => null,
        ]];

        // open bill that still carries a reference and a subject: the printed blocks grow,
        // and with them the offset the fill-in boxes are placed at. This is the combination
        // in which measuring the wrong block put the receipt box ~15 mm too low.
        yield 'open with reference' => ['esr_layout_s_open_ref', [
            'mode' => 'S',
            'recipientName' => 'Robert Schneider AG',
            'recipientAddress1' => null,
            'recipientAddress2' => null,
            'recipientStreet' => 'Rue du Lac',
            'recipientBuildingNumber' => '1268',
            'recipientPostalCode' => '2501',
            'recipientCity' => 'Biel',
            'recipientCountryCode' => 'CH',
            'senderName' => '',
            'senderAddress1' => null,
            'senderAddress2' => null,
            'senderStreet' => null,
            'senderBuildingNumber' => null,
            'senderPostalCode' => null,
            'senderCity' => null,
            'senderCountryCode' => 'CH',
            'qr_iban' => 'CH4431999123000889012',
            'iban' => 'CH5800791123000889012',
            'amount' => null,
            'reference' => '210000000003139471430009017',
            'subject' => 'Order from 15.06.2026',
        ]];

        // a named payer whose structured address is empty. Mode S emits its two address
        // lines unconditionally, so this renders empty lines where mode K would omit them -
        // an asymmetry the printed blocks have always had.
        yield 'structured without payer address' => ['esr_layout_s_bare_payer', [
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
            'senderStreet' => null,
            'senderBuildingNumber' => null,
            'senderPostalCode' => null,
            'senderCity' => null,
            'senderCountryCode' => 'CH',
            'qr_iban' => 'CH4431999123000889012',
            'iban' => 'CH5800791123000889012',
            'amount' => 199700,
            'reference' => '210000000003139471430009017',
            'subject' => null,
        ]];
    }

    /**
     * @param EsrArguments $arguments
     */
    #[DataProvider('scenarioProvider')]
    public function testEsrLayoutMatchesGolden(string $fixture, array $arguments): void
    {
        $pdf = new TracingTCPDF();
        $pdf->addPage();
        $pdf->startTrace();

        // the provider keys are the parameter names - spread as named arguments
        PDFHelper::addQrCodeEsr($pdf, ...$arguments);

        $this->assertGolden($fixture.'.txt', $pdf->traceAsText());
    }

    /**
     * The DTO entry point no longer routes through the positional one - it builds the
     * value objects and calls the renderer directly. Both paths must still draw exactly
     * the same thing.
     */
    public function testDtoPathDrawsTheSameAsThePositionalPath(): void
    {
        $positional = new TracingTCPDF();
        $positional->addPage();
        $positional->startTrace();
        PDFHelper::addQrCodeEsr(
            $positional,
            'S',
            'Robert Schneider AG', null, null, 'Rue du Lac', '1268', '2501', 'Biel', 'CH',
            'Pia Rutschmann', null, null, 'Grosse Marktgasse', '28', '9400', 'Rorschach', 'CH',
            'CH4431999123000889012',
            'CH5800791123000889012',
            199700,
            '210000000003139471430009017',
            'Order from 15.06.2026',
        );

        $dto = new TracingTCPDF();
        $dto->addPage();
        $dto->startTrace();
        PDFHelper::addEsrPayment(
            $dto,
            new EsrPayment(
                mode: EsrMode::MODE_S,
                qrIban: 'CH4431999123000889012',
                iban: 'CH5800791123000889012',
                amount: 199700,
                reference: '210000000003139471430009017',
                subject: 'Order from 15.06.2026',
            ),
            Address::structured('Robert Schneider AG', 'Rue du Lac', '1268', '2501', 'Biel', 'CH'),
            Address::structured('Pia Rutschmann', 'Grosse Marktgasse', '28', '9400', 'Rorschach', 'CH'),
        );

        $this->assertSame($positional->traceAsText(), $dto->traceAsText());
    }

    private function assertGolden(string $filename, string $actual): void
    {
        $path = self::FIXTURE_DIR.'/'.$filename;

        if ('1' === getenv('UPDATE_ESR_GOLDEN')) {
            file_put_contents($path, $actual);
        }

        $this->assertFileExists($path, sprintf('Golden file "%s" is missing - regenerate with UPDATE_ESR_GOLDEN=1.', $filename));
        $this->assertSame(file_get_contents($path), $actual, sprintf('The ESR layout no longer matches "%s".', $filename));
    }
}
