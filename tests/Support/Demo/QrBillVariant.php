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

namespace jonasarts\Bundle\TCPDFBundle\Tests\Support\Demo;

use jonasarts\SwissQrBill\Party\AddressType;
use jonasarts\SwissQrBill\Reference\ReferenceType;

/**
 * One cell of the QR-bill demo's combination matrix ({@see QrBillDemo}).
 */
final readonly class QrBillVariant
{
    public function __construct(
        public AddressType $addressType,
        public string $currency,
        public ReferenceType $referenceType,
        public bool $withAmount,
        public bool $withDebtor,
    ) {
    }

    /**
     * The short name: "S / CHF / QRR / mit Betrag / mit Zahlungspflichtigem".
     */
    public function label(): string
    {
        return implode(' / ', [
            $this->addressType->value,
            $this->currency,
            $this->referenceType->value,
            $this->withAmount ? 'mit Betrag' : 'ohne Betrag',
            $this->withDebtor ? 'mit Zahlungspflichtigem' : 'ohne Zahlungspflichtigen',
        ]);
    }

    /**
     * What each dimension means, spelled out for the page heading.
     */
    public function description(): string
    {
        return implode(', ', [
            AddressType::STRUCTURED === $this->addressType ? 'Adresstyp S (strukturiert)' : 'Adresstyp K (kombiniert)',
            'Währung '.$this->currency,
            match ($this->referenceType) {
                ReferenceType::QRR => 'QR-Referenz über QR-IBAN',
                ReferenceType::SCOR => 'Creditor Reference (ISO 11649) über IBAN',
                ReferenceType::NON => 'ohne Referenz, über IBAN',
            },
            $this->withAmount ? 'Betrag 1 949.75' : 'offener Betrag',
            $this->withDebtor ? 'Zahlungspflichtiger angegeben' : 'Feld "Zahlbar durch" leer',
        ]);
    }
}
