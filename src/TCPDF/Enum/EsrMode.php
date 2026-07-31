<?php

declare(strict_types=1);

namespace jonasarts\Bundle\TCPDFBundle\TCPDF\Enum;

/**
 * The address type used for both parties of a QR-bill.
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
     * No runtime deprecation is emitted - this sits on the rendering path of every bill,
     * and a notice per call would be noise rather than signal.
     */
    case MODE_K = 'K';
}
