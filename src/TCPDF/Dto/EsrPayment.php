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

namespace jonasarts\Bundle\TCPDFBundle\TCPDF\Dto;

use jonasarts\Bundle\TCPDFBundle\Exception\InvalidArgumentException;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Enum\EsrMode;
use jonasarts\SwissQrBill\AddressType;
use jonasarts\SwissQrBill\Exception\InvalidArgumentException as SwissQrBillInvalidArgument;
use jonasarts\SwissQrBill\Payload;

/**
 * Immutable payment value object for the Swiss QR-bill (ESR).
 *
 * Replaces the long positional parameter list of the addQrCodeEsr* family with
 * one typed object. The amount is in centimes (e.g. 1997.00 CHF -> 199700).
 *
 * The address type is given as {@see AddressType} of `jonasarts/swiss-qr-bill`, or as the
 * deprecated {@see EsrMode} with the same letter.
 */
final class EsrPayment
{
    /**
     * @throws InvalidArgumentException   if both accounts are empty
     * @throws SwissQrBillInvalidArgument if the amount is negative or above 999 999 999.99
     */
    public function __construct(
        public EsrMode|AddressType $mode,
        public string $qrIban,
        public string $iban,
        public ?int $amount = null,
        public ?string $reference = null,
        public ?string $subject = null,
        public ?string $assetSchere = null,
        public ?string $assetKreuz = null,
    ) {
        if ('' === trim($qrIban) && '' === trim($iban)) {
            throw new InvalidArgumentException('EsrPayment requires at least one of qrIban / iban');
        }

        // the same check, and the same message, as every other QR-bill entry point
        Payload::assertAmount($amount);
    }
}
