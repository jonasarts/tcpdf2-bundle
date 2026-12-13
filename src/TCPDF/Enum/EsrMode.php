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

namespace jonasarts\Bundle\TCPDFBundle\TCPDF\Enum;

use jonasarts\SwissQrBill\AddressType;

/**
 * The address type used for both parties of a QR-bill.
 *
 * Every entry point that takes an `EsrMode` also takes the {@see AddressType} with the same
 * letter, which is what this enum maps to.
 *
 * @deprecated since 8.6, use jonasarts\SwissQrBill\AddressType; removed in 9.0
 */
enum EsrMode: string
{
    /** Structured address: street, building number, postal code and town in their own fields. */
    case MODE_S = 'S';

    /**
     * Combined address: two free-form address lines.
     *
     * Deprecated. The Swiss Implementation Guidelines 2.3, in force since 21 November
     * 2025, removed the option for combined address fields; the standard now defines the
     * structured address as the only address type. Bills rendered in this mode still work
     * but no longer conform. Use {@see MODE_S} with `Address::structured()`.
     *
     * The strict QR-bill mode rejects it; the lenient one raises the deprecation of
     * `jonasarts/swiss-qr-bill` for it.
     */
    case MODE_K = 'K';
}
