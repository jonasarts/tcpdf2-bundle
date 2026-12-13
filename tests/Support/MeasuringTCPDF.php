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
 * Records every text line with its position, its box width, its measured width and the
 * font it was drawn in - measured at draw time, in the font the renderer selected.
 *
 * The QR code and the images are skipped: what is under test is the text, and generating
 * a barcode per rendering would make sweeps slow.
 */
final class MeasuringTCPDF extends TCPDF
{
    /**
     * @var list<array{text: string, x: float, y: float, width: float, measured: float, size: float, bold: bool}>
     */
    public array $lines = [];

    #[Override]
    public function drawText(string $text, float $x, float $y, float $width = 0, float $height = 0, string $align = 'L'): void
    {
        $font = $this->getFont();

        $this->lines[] = [
            'text' => $text,
            'x' => round($x, 3),
            'y' => $y,
            'width' => $width,
            'measured' => $this->measureTextWidth($text),
            'size' => $font['size'],
            'bold' => str_contains(strtoupper($font['style']), 'B'),
        ];
    }

    #[Override]
    public function drawQrCode(string $data, float $x, float $y, float $size = 46.0, string $errorCorrection = 'M'): void
    {
    }

    #[Override]
    public function drawImage(string $file, float $x, float $y, float $width, ?float $height = null): void
    {
    }

    /**
     * The lines drawn at one x position, in drawing order.
     *
     * @return list<array{text: string, x: float, y: float, width: float, measured: float, size: float, bold: bool}>
     */
    public function linesAt(float $x): array
    {
        return array_values(array_filter($this->lines, static fn (array $line): bool => $line['x'] === round($x, 3)));
    }
}
