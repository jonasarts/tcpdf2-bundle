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

namespace jonasarts\Bundle\TCPDFBundle\Tests\Support;

use jonasarts\Bundle\TCPDFBundle\TCPDF\TCPDF;
use Override;

/**
 * Test double that records the geometry of every drawMultiCell() call instead of
 * rendering it. Lets the address-box helpers be asserted on exact mm
 * coordinates without producing a PDF.
 */
final class RecordingTCPDF extends TCPDF
{
    /**
     * @var list<array{w: float, h: float, x: float, y: float, text: string, halign: string, valign: string}>
     */
    public array $multiCellCalls = [];

    /**
     * @var list<array{x1: float, y1: float, x2: float, y2: float, width: float}>
     */
    public array $lineCalls = [];

    /**
     * @var list<array{x: float, y: float, w: float, h: float}>
     */
    public array $rectCalls = [];

    /**
     * @var list<string>
     */
    public array $textColors = [];

    #[Override]
    public function drawMultiCell(
        string $text,
        float $x,
        float $y,
        float $width,
        float $height = 0,
        string $halign = 'L',
        string $valign = 'T',
        float $lineSpace = 0,
    ): void {
        $this->multiCellCalls[] = [
            'w' => $width,
            'h' => $height,
            'x' => $x,
            'y' => $y,
            'text' => $text,
            'halign' => $halign,
            'valign' => $valign,
        ];
    }

    #[Override]
    public function drawLine(float $x1, float $y1, float $x2, float $y2, float $width = 0.25, string $color = 'black'): void
    {
        $this->lineCalls[] = ['x1' => $x1, 'y1' => $y1, 'x2' => $x2, 'y2' => $y2, 'width' => $width];
    }

    #[Override]
    public function drawRect(float $x, float $y, float $width, float $height, float $lineWidth = 0.25, string $color = 'black'): void
    {
        $this->rectCalls[] = ['x' => $x, 'y' => $y, 'w' => $width, 'h' => $height];
    }

    /**
     * Recorded rather than emitted - the helpers set colours before any page exists, and
     * writing page content without a page throws.
     */
    #[Override]
    public function setTextColor(string $color = 'black'): void
    {
        $this->textColors[] = $color;
    }
}
