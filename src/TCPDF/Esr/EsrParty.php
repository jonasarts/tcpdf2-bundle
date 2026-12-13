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

namespace jonasarts\Bundle\TCPDFBundle\TCPDF\Esr;

use jonasarts\Bundle\TCPDFBundle\TCPDF\Dto\Address;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Enum\EsrMode;
use jonasarts\SwissQrBill\AddressType;
use jonasarts\SwissQrBill\Party;

/**
 * One party of a QR-bill - the creditor or the debtor.
 *
 * A thin wrapper around {@see Party} of `jonasarts/swiss-qr-bill`, which holds the same
 * fields: every method converts and delegates. The constructor takes values as-is; use
 * {@see truncated()} to apply the field limits (lenient mode).
 *
 * @deprecated since 8.6, use jonasarts\SwissQrBill\Party; removed in 9.0
 */
final readonly class EsrParty
{
    public function __construct(
        public string $name,
        public string $addressLine1 = '',
        public string $addressLine2 = '',
        public string $street = '',
        public string $buildingNumber = '',
        public string $postalCode = '',
        public string $city = '',
        public string $countryCode = 'CH',
    ) {
    }

    /**
     * Build a party from raw input, cutting every field to its permitted length.
     *
     * @see Party::truncated() - deprecated there as part of the lenient mode
     */
    public static function truncated(
        string $name,
        ?string $addressLine1,
        ?string $addressLine2,
        ?string $street,
        ?string $buildingNumber,
        ?string $postalCode,
        ?string $city,
        string $countryCode,
    ): self {
        return self::fromParty(Party::truncated($name, $addressLine1, $addressLine2, $street, $buildingNumber, $postalCode, $city, $countryCode));
    }

    /**
     * Build a party from the public {@see Address} DTO, cutting every field to its permitted
     * length like {@see truncated()}. The DTO has already checked the country code.
     */
    public static function fromAddress(Address $address): self
    {
        return self::truncated(
            $address->name,
            $address->addressLine1,
            $address->addressLine2,
            $address->street,
            $address->buildingNumber,
            $address->postalCode,
            $address->city,
            $address->countryCode,
        );
    }

    /**
     * Whether this party is named at all.
     *
     * @see Party::hasName()
     */
    public function hasName(): bool
    {
        return $this->toParty()->hasName();
    }

    /**
     * The six lines the SPC payload reserves for one party.
     *
     * @see Party::payloadLines()
     *
     * @return list<string>
     */
    public function payloadLines(EsrMode $mode): array
    {
        return $this->toParty()->payloadLines(AddressType::from($mode->value));
    }

    /**
     * The address lines printed below the name in the receipt and payment blocks.
     *
     * @see Party::displayLines()
     *
     * @return list<string>
     */
    public function displayLines(EsrMode $mode): array
    {
        return $this->toParty()->displayLines(AddressType::from($mode->value));
    }

    /**
     * The same party as the value object of `jonasarts/swiss-qr-bill`.
     *
     * @internal
     */
    public function toParty(): Party
    {
        return new Party(
            $this->name,
            $this->addressLine1,
            $this->addressLine2,
            $this->street,
            $this->buildingNumber,
            $this->postalCode,
            $this->city,
            $this->countryCode,
        );
    }

    private static function fromParty(Party $party): self
    {
        return new self(
            $party->name,
            $party->addressLine1,
            $party->addressLine2,
            $party->street,
            $party->buildingNumber,
            $party->postalCode,
            $party->city,
            $party->countryCode,
        );
    }
}
