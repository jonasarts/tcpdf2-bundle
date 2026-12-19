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

use jonasarts\Bundle\TCPDFBundle\Tests\Support\Demo\QrBillDemo;
use jonasarts\Bundle\TCPDFBundle\Tests\Support\Demo\QrBillDemoKernel;
use jonasarts\Bundle\TCPDFBundle\Tests\Support\Demo\QrBillVariant;
use jonasarts\SwissQrBill\Party\AddressType;
use jonasarts\SwissQrBill\Reference\ReferenceType;
use Override;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The dev-only demo route renders every valid QR-bill variant into one PDF.
 */
final class QrBillDemoTest extends WebTestCase
{
    #[Override]
    protected static function getKernelClass(): string
    {
        return QrBillDemoKernel::class;
    }

    public function testRouteReturnsThePdfWithASummaryAndOnePagePerValidVariant(): void
    {
        $client = self::createClient();
        $client->request('GET', QrBillDemoKernel::PATH);

        $response = $client->getResponse();
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));

        $pdf = (string) $response->getContent();
        $this->assertStringStartsWith('%PDF-', $pdf);
        // the summary page + 40 variants
        $this->assertSame(41, preg_match_all('#/Type\s*/Page[^s]#', $pdf));
    }

    public function testOnlyTheQrReferencesInEurAreSkipped(): void
    {
        ['rendered' => $rendered, 'skipped' => $skipped] = QrBillDemo::bills();

        $this->assertCount(48, QrBillDemo::matrix());
        $this->assertCount(40, $rendered);
        $this->assertCount(8, $skipped);

        foreach ($skipped as ['variant' => $variant]) {
            $this->assertSame(['EUR', ReferenceType::QRR], [$variant->currency, $variant->referenceType]);
        }

        $combined = array_filter($rendered, static fn (array $entry): bool => AddressType::COMBINED === $entry['variant']->addressType);
        $this->assertCount(20, $combined);
        foreach ($combined as ['variant' => $variant, 'bill' => $bill]) {
            $this->assertInstanceOf(QrBillVariant::class, $variant);
            $this->assertSame(AddressType::COMBINED, $bill->addressType);
        }
    }
}
