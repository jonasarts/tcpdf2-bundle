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

use jonasarts\SwissQrBill\Exception\InvalidArgumentException as SwissQrBillInvalidArgument;
use jonasarts\SwissQrBill\Party\CountryCode;

/**
 * Immutable address value object for the Swiss QR-bill (ESR).
 *
 * One object serves both parties. Use the combined-address fields
 * ($addressLine1/$addressLine2) for mode K, or the structured fields
 * ($street/$buildingNumber/$postalCode/$city) for mode S.
 *
 * The country code is checked and upper-cased by {@see CountryCode} of
 * `jonasarts/swiss-qr-bill`: two letters, not whether the code is assigned (the strict
 * QR-bill mode checks that).
 */
final class Address
{
    public string $countryCode;

    /**
     * @throws SwissQrBillInvalidArgument if the country code is not two letters
     */
    public function __construct(
        public string $name,
        public ?string $addressLine1 = null,
        public ?string $addressLine2 = null,
        public ?string $street = null,
        public ?string $buildingNumber = null,
        public ?string $postalCode = null,
        public ?string $city = null,
        string $countryCode = 'CH',
    ) {
        $this->countryCode = (new CountryCode($countryCode))->value;
    }

    /**
     * Combined-address party (mode K): name + up to two free-form address lines.
     *
     * Deprecated. The Swiss Implementation Guidelines 2.3, in force since 21 November
     * 2025, removed the option for combined address fields. Use {@see structured()}.
     *
     * @throws SwissQrBillInvalidArgument if the country code is not two letters
     */
    public static function combined(string $name, ?string $addressLine1 = null, ?string $addressLine2 = null, string $countryCode = 'CH'): self
    {
        return new self($name, $addressLine1, $addressLine2, null, null, null, null, $countryCode);
    }

    /**
     * Structured-address party (mode S): name + street/building/postal/city.
     *
     * @throws SwissQrBillInvalidArgument if the country code is not two letters
     */
    public static function structured(string $name, ?string $street, ?string $buildingNumber, ?string $postalCode, ?string $city, string $countryCode = 'CH'): self
    {
        return new self($name, null, null, $street, $buildingNumber, $postalCode, $city, $countryCode);
    }
}
