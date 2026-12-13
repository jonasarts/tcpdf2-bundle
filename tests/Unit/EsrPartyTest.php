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

namespace jonasarts\Bundle\TCPDFBundle\Tests\Unit;

use jonasarts\Bundle\TCPDFBundle\TCPDF\Enum\EsrMode;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Esr\EsrParty;
use PHPUnit\Framework\TestCase;

/**
 * Normalisation of one QR-bill party: field limits, name trimming and the per-mode
 * address lines.
 */
final class EsrPartyTest extends TestCase
{
    public function testNameIsTrimmedForEitherParty(): void
    {
        $party = EsrParty::truncated("  Robert Schneider AG \n", null, null, null, null, null, null, 'CH');

        $this->assertSame('Robert Schneider AG', $party->name);
    }

    public function testWhitespaceOnlyNameCountsAsAbsent(): void
    {
        $party = EsrParty::truncated('   ', null, null, null, null, null, null, 'CH');

        $this->assertSame('', $party->name);
        $this->assertFalse($party->hasName());
    }

    public function testNullAddressFieldsBecomeEmptyStrings(): void
    {
        $party = EsrParty::truncated('Name', null, null, null, null, null, null, 'CH');

        $this->assertSame('', $party->addressLine1);
        $this->assertSame('', $party->street);
        $this->assertSame('', $party->city);
    }

    /**
     * A value that would exceed its field is cut to exactly the permitted length,
     * ellipsis included.
     *
     * Implementation Guidelines 2.3, chapter 4.2.2: Name and Street "maximum 70
     * characters permitted", Building number and Postal code "max. 16", Town "maximum
     * 35". The ellipsis is Basic Latin and therefore within the permitted character set
     * (4.1.1).
     */
    public function testOverlongFieldsAreCutToThePermittedLength(): void
    {
        $party = EsrParty::truncated(
            str_repeat('a', 100),
            null,
            str_repeat('s', 100),
            null,
            str_repeat('b', 40),
            null,
            str_repeat('c', 60),
            'CH',
        );

        $this->assertSame(str_repeat('a', 67).'...', $party->name);
        $this->assertSame(str_repeat('b', 13).'...', $party->buildingNumber);
        $this->assertSame(str_repeat('c', 32).'...', $party->city);

        $this->assertSame(70, mb_strlen($party->name));
        $this->assertSame(70, mb_strlen($party->addressLine2));
        $this->assertSame(16, mb_strlen($party->buildingNumber));
        $this->assertSame(35, mb_strlen($party->city));
    }

    /**
     * A value that already fits is left exactly as it is.
     */
    public function testFieldsAtTheLimitAreNotTouched(): void
    {
        $exactly70 = str_repeat('a', 70);
        $party = EsrParty::truncated($exactly70, null, null, null, null, null, null, 'CH');

        $this->assertSame($exactly70, $party->name);
    }

    public function testStructuredModeUsesTheStructuredFields(): void
    {
        $party = EsrParty::truncated('Name', 'ignored 1', 'ignored 2', 'Rue du Lac', '1268', '2501', 'Biel', 'CH');

        $this->assertSame(
            ['Name', 'Rue du Lac', '1268', '2501', 'Biel', 'CH'],
            $party->payloadLines(EsrMode::MODE_S),
        );
    }

    /**
     * Mode K writes the two free-form lines and leaves the postal/city positions empty -
     * the positions still have to be present.
     */
    public function testCombinedModeLeavesThePostalPositionsEmpty(): void
    {
        $party = EsrParty::truncated('Name', 'Rue du Lac 1268', '2501 Biel', 'ignored', 'ignored', 'ignored', 'ignored', 'CH');

        $this->assertSame(
            ['Name', 'Rue du Lac 1268', '2501 Biel', '', '', 'CH'],
            $party->payloadLines(EsrMode::MODE_K),
        );
    }

    public function testPayloadAlwaysYieldsSixLines(): void
    {
        $empty = EsrParty::truncated('', null, null, null, null, null, null, 'CH');

        $this->assertCount(6, $empty->payloadLines(EsrMode::MODE_S));
        $this->assertCount(6, $empty->payloadLines(EsrMode::MODE_K));
    }
}
