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

namespace jonasarts\Bundle\TCPDFBundle\TCPDF\Layout;

use jonasarts\Bundle\TCPDFBundle\TCPDF\Types\Rect;

/**
 * The supported address-box positions, each with the millimetre area it addresses.
 *
 * Two kinds are covered. The envelope formats describe a window in a C5 or C6/5 envelope:
 * the bundle owns the layout inside it, padding the window and optionally setting a
 * "P.P." franking row above the address. The Pingen formats instead name an area
 * prescribed by the print service, into which the address is placed verbatim.
 *
 * The case values are the format strings accepted by `PDFHelper::addAddressBox()`.
 */
enum AddressBoxFormat: string
{
    /** C5 envelope, window left. */
    case C5 = 'C5';

    /** C5 envelope, window right. */
    case C5_RIGHT = 'C5Right';

    /** C6/5 document pocket, window right. */
    case C65 = 'C65';

    /**
     * Pingen address area, left.
     *
     * @see https://help.pingen.com/de/vorlagen-und-postanforderungen/layout-anforderungen
     */
    case C5_LEFT_PINGEN = 'C5Left4Pingen';

    /** Pingen address area, right. */
    case C5_RIGHT_PINGEN = 'C5Right4Pingen';

    /**
     * Padding applied inside an envelope window before the address is set.
     */
    public const WINDOW_PADDING = 5.0;

    /**
     * The envelope window, or the prescribed area, in millimetres.
     */
    public function area(): Rect
    {
        return match ($this) {
            self::C5 => new Rect(20, 45, 100, 45),
            self::C5_RIGHT => new Rect(100, 45, 100, 45),
            self::C65 => new Rect(105, 35, 95, 45),
            self::C5_LEFT_PINGEN => new Rect(22, 60, 85.5, 25.5),
            self::C5_RIGHT_PINGEN => new Rect(118, 60, 85.5, 25.5),
        };
    }

    /**
     * Whether the area comes from an external specification and is therefore used
     * unpadded, with the address placed as one block and no franking row.
     */
    public function isPrescribedArea(): bool
    {
        return match ($this) {
            self::C5_LEFT_PINGEN, self::C5_RIGHT_PINGEN => true,
            default => false,
        };
    }
}
