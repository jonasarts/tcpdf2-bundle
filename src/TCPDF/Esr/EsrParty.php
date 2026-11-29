<?php

declare(strict_types=1);

/*
 * This file is part of the TCPDF bundle package.
 *
 * (c) Jonas Hauser <symfony@jonasarts.com>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace jonasarts\Bundle\TCPDFBundle\TCPDF\Esr;

use jonasarts\Bundle\TCPDFBundle\TCPDF\Dto\Address;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Enum\EsrMode;

/**
 * One party of a QR-bill - the creditor or the debtor - with its fields already
 * normalised to what the standard allows.
 *
 * Both address forms live on the same object: the free-form lines used by mode K, and the
 * structured street/building/postal/city used by mode S. Which of them is written is
 * decided per mode by {@see payloadLines()}, so the callers no longer branch on the mode
 * themselves.
 *
 * The constructor takes values as-is; use {@see truncated()} to apply the field limits.
 */
final readonly class EsrParty
{
    /**
     * Field limits from the QR-bill implementation guidelines. A value that would exceed
     * its limit is cut and marked with an ellipsis, which is counted against the limit.
     */
    private const MAX_NAME = 70;

    private const MAX_ADDRESS_LINE = 70;

    private const MAX_STREET = 70;

    private const MAX_BUILDING_NUMBER = 16;

    private const MAX_POSTAL_CODE = 16;

    private const MAX_CITY = 35;

    private const ELLIPSIS = '...';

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
     * The name is trimmed first. Surrounding whitespace would otherwise count against the
     * field limit and, for a debtor, make an effectively empty name read as present.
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
        return new self(
            self::clip(trim($name), self::MAX_NAME),
            self::clip($addressLine1 ?? '', self::MAX_ADDRESS_LINE),
            self::clip($addressLine2 ?? '', self::MAX_ADDRESS_LINE),
            self::clip($street ?? '', self::MAX_STREET),
            self::clip($buildingNumber ?? '', self::MAX_BUILDING_NUMBER),
            self::clip($postalCode ?? '', self::MAX_POSTAL_CODE),
            self::clip($city ?? '', self::MAX_CITY),
            $countryCode,
        );
    }

    /**
     * Build a party from the public {@see Address} DTO.
     *
     * The country code is already validated and upper-cased by the DTO's constructor, so
     * nothing is re-checked here.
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
     * Whether this party is named at all. An unnamed debtor turns the amount and address
     * areas into corner-marked fields for the payer to fill in by hand.
     */
    public function hasName(): bool
    {
        // only an empty name is "no name": "0" is encoded, so it is printed too
        return '' !== $this->name;
    }

    /**
     * The six lines the SPC payload reserves for one party: the name, four address lines
     * whose meaning depends on the address type, and the country code.
     *
     * @return list<string>
     */
    public function payloadLines(EsrMode $mode): array
    {
        $address = match ($mode) {
            EsrMode::MODE_S => [$this->street, $this->buildingNumber, $this->postalCode, $this->city],
            EsrMode::MODE_K => [$this->addressLine1, $this->addressLine2, '', ''],
        };

        return [$this->name, ...$address, $this->countryCode];
    }

    /**
     * The address lines printed below the name in the receipt and payment blocks.
     *
     * Note the asymmetry between the modes, which the printed output has always had:
     * mode S emits both of its lines unconditionally, so a party without a structured
     * address produces two empty lines, while mode K drops a blank line. Changing this
     * would move text on every bill, so it is preserved deliberately.
     *
     * @return list<string>
     */
    public function displayLines(EsrMode $mode): array
    {
        if (EsrMode::MODE_S === $mode) {
            return [
                trim($this->street.' '.$this->buildingNumber),
                trim($this->postalCode.' '.$this->city),
            ];
        }

        return array_values(array_filter(
            [$this->addressLine1, $this->addressLine2],
            static fn (string $line): bool => '' !== $line,
        ));
    }

    /**
     * mb_strimwidth()'s width argument already covers the trim marker, so the limit is
     * passed through unchanged - the result is at most $limit characters including the
     * ellipsis, which is what "maximum N characters permitted" asks for.
     */
    private static function clip(string $value, int $limit): string
    {
        return mb_strimwidth($value, 0, $limit, self::ELLIPSIS, 'UTF-8');
    }
}
