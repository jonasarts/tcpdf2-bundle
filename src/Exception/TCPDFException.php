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

use Throwable;

/**
 * Base interface of every exception this bundle throws.
 *
 * Catch it to handle any error of the bundle in one place; the concrete classes
 * also extend the matching SPL exception, so existing `catch` blocks for those
 * keep working.
 *
 * Exceptions of `jonasarts/swiss-qr-bill` (`InvalidQrBillException` in the strict
 * QR-bill mode, its `InvalidArgumentException` for an amount out of range or a
 * malformed country code) pass through unchanged: they implement that library's
 * `jonasarts\SwissQrBill\Exception\SwissQrBillException`, not this interface.
 * All of them extend `\InvalidArgumentException`.
 */
interface TCPDFException extends Throwable
{
}
