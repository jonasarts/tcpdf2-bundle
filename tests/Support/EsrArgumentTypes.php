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

/**
 * PHPStan types of the named arguments the tests spread into the positional QR-bill
 * entry points ({@see \jonasarts\Bundle\TCPDFBundle\TCPDF\PDFHelper::addQrCodeEsr()},
 * `TCPDF::addQrCodeEsrFooter()` / `addQrCodeEsrPage()`), so a spread call is checked
 * against the signature. Holds no code; import the types with `@phpstan-import-type`.
 *
 * @phpstan-type EsrArguments array{
 *     mode: string,
 *     recipientName: string,
 *     recipientAddress1: string|null,
 *     recipientAddress2: string|null,
 *     recipientStreet: string|null,
 *     recipientBuildingNumber: string|null,
 *     recipientPostalCode: string|null,
 *     recipientCity: string|null,
 *     recipientCountryCode: string,
 *     senderName: string,
 *     senderAddress1: string|null,
 *     senderAddress2: string|null,
 *     senderStreet: string|null,
 *     senderBuildingNumber: string|null,
 *     senderPostalCode: string|null,
 *     senderCity: string|null,
 *     senderCountryCode: string,
 *     qr_iban: string,
 *     iban: string,
 *     amount: int|null,
 *     reference: string|null,
 *     subject: string|null,
 *     asset_schere?: string|null,
 *     asset_kreuz?: string|null,
 * }
 * @phpstan-type EsrArgumentsOverride array{
 *     mode?: string,
 *     recipientName?: string,
 *     recipientAddress1?: string|null,
 *     recipientAddress2?: string|null,
 *     recipientStreet?: string|null,
 *     recipientBuildingNumber?: string|null,
 *     recipientPostalCode?: string|null,
 *     recipientCity?: string|null,
 *     recipientCountryCode?: string,
 *     senderName?: string,
 *     senderAddress1?: string|null,
 *     senderAddress2?: string|null,
 *     senderStreet?: string|null,
 *     senderBuildingNumber?: string|null,
 *     senderPostalCode?: string|null,
 *     senderCity?: string|null,
 *     senderCountryCode?: string,
 *     qr_iban?: string,
 *     iban?: string,
 *     amount?: int|null,
 *     reference?: string|null,
 *     subject?: string|null,
 *     asset_schere?: string|null,
 *     asset_kreuz?: string|null,
 * }
 */
final class EsrArgumentTypes
{
    private function __construct()
    {
    }
}
