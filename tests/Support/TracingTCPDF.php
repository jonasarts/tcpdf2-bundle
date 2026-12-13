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
 * Test double that records every drawing call as one ordered, human-readable trace
 * instead of rendering it.
 *
 * Unlike {@see RecordingTCPDF}, which groups calls by type and is aimed at asserting a
 * handful of millimetre coordinates, this double preserves the *interleaving* of the
 * calls. That is what a golden-file regression on a long layout routine needs: the
 * sequence itself is the contract.
 *
 * Nothing is emitted into a real document and no font has to be resolved. A page has to
 * be started all the same, as on a real document: the QR-bill is placed against the
 * bottom edge of the current page.
 */
final class TracingTCPDF extends TCPDF
{
    /**
     * Height that {@see measureHtmlHeight()} reports back to the caller.
     *
     * Stubbed on purpose: the real measurement depends on font metrics and would make the
     * golden files drift for reasons that have nothing to do with the layout code. The
     * call itself is still traced, so a change in *what* gets measured is caught.
     */
    public const float MEASURED_HTML_HEIGHT = 42.0;

    /**
     * One entry per call, in the order they happened, formatted as `name(arg, arg, …)`.
     *
     * @var list<string>
     */
    public array $trace = [];

    /**
     * The distinct HTML blocks passed to {@see addHTMLCell()} / {@see measureHtmlHeight()},
     * referenced from the trace as `"html#<index>"`.
     *
     * Kept out of the trace so that a diff on the markup stays line-precise instead of
     * collapsing into one very long line.
     *
     * @var list<string>
     */
    public array $htmlBlocks = [];

    /**
     * Begin recording, discarding anything traced so far.
     *
     * Constructing the document already selects the default font; call this right before
     * the routine under test so that setup does not leak into the golden file.
     */
    public function startTrace(): void
    {
        $this->trace = [];
        $this->htmlBlocks = [];
    }

    /**
     * Recorded *and* delegated: the document keeps the selected font in a private property
     * that `addPage()` reads back, so a double that only records would leave it
     * uninitialised. Nothing reaches the page while no page has been started.
     *
     * The defaults repeat the parent's: its DEFAULT_FONT_* constants are private, so
     * `self::DEFAULT_FONT_FAMILY` here would be an undefined constant once a default is used.
     */
    #[Override]
    public function setFont(string $family = 'helvetica', string $style = '', float $size = 10.0): void
    {
        $this->record('setFont', $family, $style, $size);

        parent::setFont($family, $style, $size);
    }

    #[Override]
    public function drawText(string $text, float $x, float $y, float $width = 0, float $height = 0, string $align = 'L'): void
    {
        $this->record('drawText', $text, $x, $y, $width, $height, $align);
    }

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
        $this->record('drawMultiCell', $text, $x, $y, $width, $height, $halign, $valign, $lineSpace);
    }

    #[Override]
    public function drawLine(float $x1, float $y1, float $x2, float $y2, float $width = 0.25, string $color = 'black'): void
    {
        $this->record('drawLine', $x1, $y1, $x2, $y2, $width, $color);
    }

    #[Override]
    public function drawRect(float $x, float $y, float $width, float $height, float $lineWidth = 0.25, string $color = 'black'): void
    {
        $this->record('drawRect', $x, $y, $width, $height, $lineWidth, $color);
    }

    #[Override]
    public function setTextColor(string $color = 'black'): void
    {
        $this->record('setTextColor', $color);
    }

    /**
     * The asset path is recorded by basename - the absolute path is machine-specific.
     */
    #[Override]
    public function drawImage(string $file, float $x, float $y, float $width, ?float $height = null): void
    {
        $this->record('drawImage', basename($file), $x, $y, $width, $height);
    }

    #[Override]
    public function drawQrCode(string $data, float $x, float $y, float $size = 46.0, string $errorCorrection = 'M'): void
    {
        $this->record('drawQrCode', $data, $x, $y, $size, $errorCorrection);
    }

    /**
     * @param array<string, mixed>|null $cell
     * @param array<string, mixed>      $styles
     */
    #[Override]
    public function addHTMLCell(
        string $html,
        float $posx = 0,
        float $posy = 0,
        float $width = 0,
        float $height = 0,
        ?array $cell = null,
        array $styles = [],
    ): void {
        $this->record('addHTMLCell', $this->htmlRef($html), $posx, $posy, $width, $height);
    }

    #[Override]
    public function measureHtmlHeight(string $html, float $width): float
    {
        $this->record('measureHtmlHeight', $this->htmlRef($html), $width);

        return self::MEASURED_HTML_HEIGHT;
    }

    /**
     * The recorded trace as a golden-file body (one call per line, trailing newline).
     */
    public function traceAsText(): string
    {
        return implode("\n", $this->trace)."\n";
    }

    /**
     * The recorded HTML blocks as a golden-file body, each preceded by its reference
     * marker so the file can be read alongside the trace.
     */
    public function htmlBlocksAsText(): string
    {
        $out = '';
        foreach ($this->htmlBlocks as $index => $html) {
            $out .= sprintf("----- html#%d -----\n", $index).$html."\n";
        }

        return $out;
    }

    /**
     * Register an HTML block and return the token the trace refers to it by. Identical
     * markup reuses its index, which makes "the same block is measured twice" visible.
     */
    private function htmlRef(string $html): string
    {
        $index = array_search($html, $this->htmlBlocks, true);
        if (false === $index) {
            $this->htmlBlocks[] = $html;
            $index = \count($this->htmlBlocks) - 1;
        }

        return 'html#'.$index;
    }

    private function record(string $name, mixed ...$args): void
    {
        $this->trace[] = $name.'('.implode(', ', array_map($this->format(...), $args)).')';
    }

    private function format(mixed $value): string
    {
        return match (true) {
            null === $value => 'null',
            \is_bool($value) => $value ? 'true' : 'false',
            \is_int($value), \is_float($value) => $this->number((float) $value),
            default => json_encode($value, \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR),
        };
    }

    /**
     * Fixed precision keeps the golden files stable across platforms; the layout is
     * specified in whole or half millimetres, so three decimals is plenty.
     */
    private function number(float $value): string
    {
        $formatted = sprintf('%.3f', $value);

        return '-0.000' === $formatted ? '0.000' : $formatted;
    }
}
