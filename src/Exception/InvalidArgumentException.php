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

namespace jonasarts\Bundle\TCPDFBundle\Exception;

/**
 * An argument the bundle does not accept, e.g. an unknown page format or
 * orientation, an extra allowed path that does not resolve, an image it cannot
 * measure, a QR-bill outer border out of range, an address type other than "S"/"K",
 * the lenient QR-bill mode, a page too narrow for the QR-bill, a QR-bill asset that is
 * missing or that the document cannot draw, or an unknown address-box format.
 *
 * Extends the SPL {@see \InvalidArgumentException}, which the bundle threw
 * before 9.0 (same message), so callers catching that keep working.
 */
final class InvalidArgumentException extends \InvalidArgumentException implements TCPDFException
{
}
