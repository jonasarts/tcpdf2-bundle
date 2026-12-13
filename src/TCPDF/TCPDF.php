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

namespace jonasarts\Bundle\TCPDFBundle\TCPDF;

use Closure;
use Com\Tecnick\Pdf\Tcpdf as BaseTcpdf;
use jonasarts\Bundle\TCPDFBundle\Exception\InvalidArgumentException;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Dto\Address;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Dto\EsrPayment;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Esr\EsrBillRenderer;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Esr\EsrLayout;
use jonasarts\SwissQrBill\Exception\InvalidArgumentException as SwissQrBillInvalidArgument;
use jonasarts\SwissQrBill\Exception\InvalidQrBillException;
use jonasarts\SwissQrBill\Mode;
use jonasarts\SwissQrBill\Party\AddressType;
use Override;
use ReflectionClass;
use ReflectionFunction;

/**
 * TCPDF Service.
 *
 * Built on {@see BaseTcpdf} (`tecnickcom/tc-lib-pdf`), the modern successor
 * of the legacy `tecnickcom/tcpdf` engine.
 *
 * A documented extension point: applications extend it for document types of their own
 * (docs/02-basic-usage.md, "Extending the service"), so it stays non-final. Its public
 * and protected API follows SemVer. The QR-bill and address-box renderers draw through
 * the public primitives, so an override of one of them applies to those as well.
 *
 * Two things the upstream engine does not do for us are handled here:
 *
 * - **Fonts.** tc-lib-pdf ships no font definitions; they are normally generated into
 *   `vendor/tecnickcom/tc-lib-pdf-font/target/fonts/` by a `make fonts` build step that a
 *   plain `composer install` never runs. This bundle carries the four Helvetica metrics it
 *   needs in `Resources/assets/fonts/` and points `K_PATH_FONTS` at them, so no build step
 *   is required. An application that defines the constant first keeps full control.
 * - **The file sandbox.** tc-lib-pdf only reads local resources from an allowlist, which by
 *   default does not cover this bundle. The bundled QR-bill images and fonts are added to
 *   it in {@see buildAllowedPaths()}.
 *
 * The two meet where an application brings its own fonts: that directory has to be named
 * twice, once as `K_PATH_FONTS` so the lookup finds it and once as an extra allowed path so
 * the sandbox permits reading it.
 *
 * @phpstan-import-type TBBox from \Com\Tecnick\Pdf\Base
 */
class TCPDF extends BaseTcpdf
{
    /**
     * Page formats in millimetres, keyed by name.
     *
     * @var array<string, array{0: float, 1: float}>
     */
    private const array FORMATS = [
        'A3' => [297.0, 420.0],
        'A4' => [210.0, 297.0],
        'A5' => [148.0, 210.0],
        'A6' => [105.0, 148.0],
    ];

    private const string DEFAULT_FONT_FAMILY = 'helvetica';

    private const float DEFAULT_FONT_SIZE = 10.0;

    /**
     * Stroke width of the corner marks framing a "fill in by hand" area: 0.75 pt, as the
     * QR-bill Style Guide prescribes.
     */
    private const CORNER_RECT_LINE_WIDTH = 0.75 * 25.4 / 72;

    /**
     * Length of each arm of a corner mark. The Style Guide states them as 3 x 3 mm.
     */
    private const float CORNER_MARK_ARM = 3.0;

    private ?Closure $header_closure = null;

    private ?Closure $footer_closure = null;

    private readonly string $defaultOrientation;

    private readonly string $defaultFormat;

    /**
     * Current font family/style/size, re-applied when a new page starts.
     *
     * @var array{family: string, style: string, size: float}
     */
    private array $currentFont;

    /**
     * Outer print border of the QR-bill, see {@see setEsrOuterBorder()}.
     */
    private float $esrOuterBorder = EsrLayout::OUTER_BORDER;

    /**
     * How strictly the QR-bill entry points check a bill, see {@see setQrBillMode()}.
     */
    private Mode $qrBillMode = Mode::STRICT;

    /**
     * The extra allowed paths of the constructor, resolved.
     *
     * @var list<string>
     */
    private readonly array $extraAllowedPaths;

    /**
     * Font subsetting is off by default because the bundled Helvetica faces are Core fonts:
     * every reader supplies them, nothing is embedded, and subsetting them saves nothing.
     * A document set in an embedded Unicode TTF is the opposite case — the whole font program
     * travels with it, which is worth roughly 360 kB per face against roughly 40 kB subsetted.
     * Turn it on whenever the document uses a font of your own.
     *
     * @param string        $orientation       'P' (portrait) or 'L' (landscape)
     * @param string        $unit              measurement unit, 'mm' by default
     * @param string        $format            page format name, see {@see FORMATS}
     * @param array<string> $extraAllowedPaths additional trusted directories for local
     *                                         images, fonts and imported PDFs; each must
     *                                         resolve to an existing path
     * @param bool          $subsetFonts       embed only the glyphs the document actually uses
     *
     * @throws InvalidArgumentException if $format or $orientation is unknown, or an extra
     *                                  allowed path is empty or does not resolve
     */
    public function __construct(
        string $orientation = 'P',
        string $unit = 'mm',
        string $format = 'A4',
        array $extraAllowedPaths = [],
        bool $subsetFonts = false,
    ) {
        $orientation = strtoupper($orientation);
        if ('P' !== $orientation && 'L' !== $orientation) {
            throw new InvalidArgumentException(sprintf('Unknown page orientation "%s", expected "P" or "L".', $orientation));
        }

        $format = strtoupper($format);
        if (!isset(self::FORMATS[$format])) {
            throw new InvalidArgumentException(sprintf('Unknown page format "%s", expected one of: %s.', $format, implode(', ', array_keys(self::FORMATS))));
        }

        $this->defaultOrientation = $orientation;
        $this->defaultFormat = $format;

        $this->registerFontPath();

        // resolved once: the probe of measureHtmlHeight() gets the result, not the raw
        // input, so a bad path is reported here, where it is passed, and only once
        $this->extraAllowedPaths = $this->resolveExtraAllowedPaths($extraAllowedPaths);

        // The flag has to reach the parent constructor: it builds the font stack from it, so
        // setting the inherited property afterwards is too late and silently does nothing.
        // __construct($unit, $isunicode, $subsetfont, $compress, $mode, $objEncrypt, $fileOptions, $cache)
        parent::__construct(
            $unit,
            true,
            $subsetFonts,
            true,
            '',
            null,
            ['allowedPaths' => $this->buildAllowedPaths()],
        );

        // must not read $this->currentFont here - it is only initialised by setFont() itself
        $this->setFont(self::DEFAULT_FONT_FAMILY, '', self::DEFAULT_FONT_SIZE);
    }

    // region assets

    /**
     * Absolute path of the bundled asset directory.
     */
    public static function assetsPath(): string
    {
        return \dirname(__DIR__).'/Resources/assets';
    }

    /**
     * Absolute path of the bundled font definitions.
     */
    public static function fontsPath(): string
    {
        return self::assetsPath().'/fonts';
    }

    /**
     * Absolute path of the bundled QR-bill images.
     */
    public static function imagesPath(): string
    {
        return self::assetsPath().'/images';
    }

    /**
     * Point `K_PATH_FONTS` at the bundled definitions unless the application already set it.
     *
     * Passing the definition file explicitly to {@see setFont()} covers direct calls, but the
     * HTML/CSS renderer resolves fonts by family name through the engine's own lookup, which
     * only honours this constant. Without it, any bold or italic run inside printed HTML — the
     * QR-bill uses both — aborts with "unable to read file: helveticab.json".
     *
     * Defining it is therefore required, not merely convenient. An application that wants a
     * different font set defines the constant before the first PDF is built — and passes the
     * same directory as an extra allowed path, because definitions are read through the file
     * sandbox like any other local resource. Setting the constant alone leaves the lookup
     * pointing at a directory the engine then refuses to read.
     */
    private function registerFontPath(): void
    {
        if (!\defined('K_PATH_FONTS')) {
            \define('K_PATH_FONTS', self::fontsPath().'/');
        }
    }

    /**
     * Trusted directories for the engine's local-file sandbox.
     *
     * Passing `allowedPaths` replaces the engine defaults rather than extending them, so the
     * upstream `vendor/tecnickcom/` tree and the system temp directory are re-added here.
     *
     * The extra paths are added as {@see resolveExtraAllowedPaths()} resolved them.
     *
     * @return list<string>
     */
    private function buildAllowedPaths(): array
    {
        $paths = [
            sys_get_temp_dir(),
            self::assetsPath(),
            // vendor/tecnickcom - keeps upstream-generated fonts usable as an alternative
            \dirname((string) (new ReflectionClass(BaseTcpdf::class))->getFileName(), 3),
        ];

        $resolved = [];
        foreach ($paths as $path) {
            $real = realpath($path);
            if (false !== $real) {
                $resolved[] = $real;
            }
        }

        return array_values(array_unique([...$resolved, ...$this->extraAllowedPaths]));
    }

    /**
     * The extra allowed paths, each resolved to its real path.
     *
     * A path that does not resolve is rejected, so a typo shows where it is made and not as
     * the engine refusing to read a file later. An empty path counts as one that does not
     * resolve: realpath() would turn it into the working directory and open all of it.
     *
     * @param array<string> $extra
     *
     * @return list<string>
     *
     * @throws InvalidArgumentException if a path is empty or does not resolve
     */
    private function resolveExtraAllowedPaths(array $extra): array
    {
        $resolved = [];
        foreach ($extra as $path) {
            $real = '' === trim($path) ? false : realpath($path);
            if (false === $real) {
                throw new InvalidArgumentException(sprintf('The allowed path "%s" cannot be resolved.', $path));
            }

            $resolved[] = $real;
        }

        return $resolved;
    }

    // endregion

    // region fonts

    /**
     * Select the current font.
     *
     * Bundled families are resolved to their definition file automatically; unknown families
     * are passed through to the engine, which resolves them via `K_PATH_FONTS` as usual.
     *
     * @param string $style '', 'B', 'I' or 'BI'
     */
    public function setFont(string $family = self::DEFAULT_FONT_FAMILY, string $style = '', float $size = self::DEFAULT_FONT_SIZE): void
    {
        $this->currentFont = ['family' => $family, 'style' => $style, 'size' => $size];

        [$family, $style] = $this->engineFont($family, $style);
        $this->font->insert($this->pon, $family, $style, $size, null, null, $this->resolveFontFile($family, $style));

        // Selecting a font only updates the font stack. The engine writes the `Tf` operator
        // into the content stream when a page starts, so a mid-page switch has to emit it
        // explicitly - otherwise the following text silently keeps the previous font.
        if ($this->page->getPageId() >= 0) {
            $this->page->addContent($this->font->getOutCurrentFont());
        }
    }

    /**
     * Current font family, style and size.
     *
     * @return array{family: string, style: string, size: float}
     */
    public function getFont(): array
    {
        return $this->currentFont;
    }

    /**
     * The family/style pair as the engine has to see it.
     *
     * 'helveticaB' ({@see PDFHelper::FONT_BOLD}) is the TCPDF 6 name of the bold face. The
     * engine takes a family name literally and would reference a font called "helveticab",
     * which is not one of the standard 14 - so it is handed over as Helvetica in bold.
     *
     * @return array{0: string, 1: string}
     */
    private function engineFont(string $family, string $style): array
    {
        if ('helveticab' !== strtolower($family)) {
            return [$family, $style];
        }

        return ['helvetica', str_contains(strtoupper($style), 'B') ? $style : 'B'.$style];
    }

    /**
     * Map a family/style pair onto a bundled definition file.
     *
     * Returns an empty string for families this bundle does not carry, which makes the engine
     * fall back to its own lookup.
     */
    private function resolveFontFile(string $family, string $style): string
    {
        if ('helvetica' !== strtolower($family)) {
            return '';
        }

        $suffix = '';
        $style = strtoupper($style);
        if (str_contains($style, 'B')) {
            $suffix .= 'b';
        }

        if (str_contains($style, 'I')) {
            $suffix .= 'i';
        }

        $file = self::fontsPath().'/helvetica'.$suffix.'.json';

        return is_file($file) ? $file : '';
    }

    // endregion

    // region pages

    /**
     * Add a page, defaulting to the format and orientation given to the constructor.
     *
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    #[Override]
    public function addPage(array $data = []): array
    {
        $data['format'] ??= $this->defaultFormat;
        $data['orientation'] ??= $this->defaultOrientation;

        $page = parent::addPage($data);

        // a new page resets the graphics state - restore the selected font
        $this->setFont($this->currentFont['family'], $this->currentFont['style'], $this->currentFont['size']);

        return $page;
    }

    /**
     * Number of pages added so far.
     */
    public function getNumPages(): int
    {
        return \count($this->page->getPages());
    }

    /**
     * Width of the current page in the document unit.
     */
    public function getPageWidth(int $pid = -1): float
    {
        return (float) $this->page->getPage($pid)['width'];
    }

    /**
     * Height of the current page in the document unit.
     */
    public function getPageHeight(int $pid = -1): float
    {
        return (float) $this->page->getPage($pid)['height'];
    }

    // endregion

    // region drawing primitives

    /**
     * Draw a straight line.
     */
    public function drawLine(float $x1, float $y1, float $x2, float $y2, float $width = 0.25, string $color = 'black'): void
    {
        $this->page->addContent($this->graph->getLine($x1, $y1, $x2, $y2, [
            'lineWidth' => $width,
            'lineColor' => $color,
        ]));
    }

    /**
     * Draw a single line of text at an absolute position, without a cell box.
     *
     * @param string $align '' or 'L' (left), 'C' (centre), 'R' (right)
     */
    public function drawText(string $text, float $x, float $y, float $width = 0, float $height = 0, string $align = 'L'): void
    {
        $this->addTextCell($text, -1, $x, $y, $width, $height, halign: $align, drawcell: false);
    }

    /**
     * Draw wrapped, multi-line text inside a box, without a cell border.
     *
     * The replacement for the legacy `MultiCell()`: line breaks in $text are honoured and long
     * lines wrap at $width.
     *
     * @param string $halign    '', 'L', 'C', 'R' or 'J'
     * @param string $valign    'T', 'M' or 'B'
     * @param float  $lineSpace extra leading between lines, in the document unit
     */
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
        $this->addTextCell($text, -1, $x, $y, $width, $height, 0, $lineSpace, $valign, $halign, drawcell: false);
    }

    /**
     * Draw a rectangle outline (the legacy `Rect()`, used for debug overlays).
     */
    public function drawRect(float $x, float $y, float $width, float $height, float $lineWidth = 0.25, string $color = 'black'): void
    {
        // unlike getLine(), getRect() takes one style per drawn side
        $this->page->addContent($this->graph->getRect($x, $y, $width, $height, 'S', [[
            'lineWidth' => $lineWidth,
            'lineColor' => $color,
        ]]));
    }

    /**
     * Draw only the four corners of a rectangle.
     *
     * The mark used on payment slips to frame an area that is to be filled in by hand.
     */
    public function drawCornerRect(float $x, float $y, float $width, float $height, float $lineWidth = self::CORNER_RECT_LINE_WIDTH): void
    {
        $dx = self::CORNER_MARK_ARM;
        $dy = self::CORNER_MARK_ARM;

        // tl
        $this->drawLine($x, $y, $x + $dx, $y, $lineWidth);
        $this->drawLine($x, $y, $x, $y + $dy, $lineWidth);

        // tr
        $this->drawLine($x + $width - $dx, $y, $x + $width, $y, $lineWidth);
        $this->drawLine($x + $width, $y, $x + $width, $y + $dy, $lineWidth);

        // bl
        $this->drawLine($x, $y + $height, $x + $dx, $y + $height, $lineWidth);
        $this->drawLine($x, $y + $height - $dy, $x, $y + $height, $lineWidth);

        // br
        $this->drawLine($x + $width - $dx, $y + $height, $x + $width, $y + $height, $lineWidth);
        $this->drawLine($x + $width, $y + $height - $dy, $x + $width, $y + $height, $lineWidth);
    }

    /**
     * Set the colour used for text and fills.
     *
     * Accepts any notation understood by `tc-lib-color`, e.g. 'black', '#333333',
     * 'cmyk(0,0,0,80)' or 'rgb(0,0,0)'.
     */
    public function setTextColor(string $color = 'black'): void
    {
        $this->page->addContent($this->graph->getStyleCmd(['fillColor' => $color]));
    }

    /**
     * Place an image. Omitting the height keeps the source aspect ratio.
     *
     * @throws InvalidArgumentException         if the height is omitted and the file cannot be measured
     * @throws \Com\Tecnick\Pdf\Image\Exception if the engine cannot read the file (it is outside
     *                                          the allowed paths) or import it; passed through
     * @throws \Com\Tecnick\File\Exception      if reading the file fails; passed through
     */
    public function drawImage(string $file, float $x, float $y, float $width, ?float $height = null): void
    {
        if (null === $height) {
            $size = @getimagesize($file);
            if (false === $size) {
                throw new InvalidArgumentException(sprintf('Unable to read image dimensions from "%s".', $file));
            }

            $height = $width * ($size[1] / $size[0]);
        }

        $iid = $this->image->add($file, null, null, false, 100, true, []);
        $this->page->addContent($this->image->getSetImage($iid, $x, $y, $width, $height, $this->getPageHeight()));
    }

    /**
     * Render a QR code as filled rectangles.
     *
     * The engine has no "draw barcode here" call; the barcode component yields the module
     * rectangles relative to the requested size, which are painted onto the page.
     */
    public function drawQrCode(string $data, float $x, float $y, float $size = 46.0, string $errorCorrection = 'M'): void
    {
        // the barcode component sizes in whole units; the module rectangles it returns are
        // fractional and still span exactly $size
        $barcode = $this->barcode->getBarcodeObj('QRCODE,'.$errorCorrection, $data, (int) round($size), (int) round($size), 'black');

        $content = '';
        foreach ($barcode->getBarsArrayXYWH() as [$bx, $by, $bw, $bh]) {
            $content .= $this->graph->getBasicRect($x + $bx, $y + $by, $bw, $bh, 'f');
        }

        $this->page->addContent($content);
    }

    /**
     * Widen the QR-bill's outer print border.
     *
     * The standard prescribes 5 mm, which is the default. Printers whose non-printable
     * edge is wider than that cut the receipt off; passing a larger value moves the text
     * inwards so it survives. The prescribed fill-in fields keep their position and size
     * either way, and the columns lose the millimetres the border gains.
     *
     * @param float $millimetres between {@see EsrLayout::OUTER_BORDER_MIN} and
     *                           {@see EsrLayout::OUTER_BORDER_MAX}
     *
     * @throws InvalidArgumentException if the value is outside that range
     */
    public function setEsrOuterBorder(float $millimetres): void
    {
        // written as "accept if inside" so NaN, for which every comparison is false, fails too
        if (!($millimetres >= EsrLayout::OUTER_BORDER_MIN) || !($millimetres <= EsrLayout::OUTER_BORDER_MAX)) {
            throw new InvalidArgumentException(sprintf('The QR-bill outer border must be between %g and %g mm, got %g.', EsrLayout::OUTER_BORDER_MIN, EsrLayout::OUTER_BORDER_MAX, $millimetres));
        }

        $this->esrOuterBorder = $millimetres;
    }

    /**
     * The outer print border the QR-bill is rendered with.
     */
    public function getEsrOuterBorder(): float
    {
        return $this->esrOuterBorder;
    }

    /**
     * How strictly the QR-bill entry points of this document check a bill, unless a call
     * passes its own `$qrBillMode`.
     *
     * Only {@see Mode::STRICT} is supported since 9.0: it checks the bill against the
     * QR-bill standard and throws {@see InvalidQrBillException} with every violation, before
     * a page is started or anything is drawn. The lenient mode of 8.x (over-long values cut,
     * little checked) was removed in 9.0.
     *
     * @throws InvalidArgumentException if $mode is {@see Mode::LENIENT}
     */
    public function setQrBillMode(Mode $mode): void
    {
        $this->qrBillMode = PDFHelper::strictOnly($mode);
    }

    /**
     * See {@see setQrBillMode()}.
     */
    public function getQrBillMode(): Mode
    {
        return $this->qrBillMode;
    }

    /**
     * Width in millimetres that the given text occupies in the selected font.
     *
     * Exposes the engine's own measurement, which is what makes it possible to break lines
     * to an exact column width instead of handing the job to the HTML renderer.
     */
    public function measureTextWidth(string $text): float
    {
        return $this->getStringWidth($text);
    }

    /**
     * Height in millimetres that the given HTML occupies at the given width.
     *
     * The result follows the currently selected font: select the same face and size the
     * content will be drawn at, or the measurement does not describe it.
     *
     * Rendered off-page onto a throwaway page so nothing is emitted into the document.
     */
    public function measureHtmlHeight(string $html, float $width): float
    {
        // $this->unit is the engine's own property, set by the parent constructor.
        // A separate document, not `clone $this`: cloning is shallow, so the probe would
        // share this document's page collection and every measurement would leave a blank
        // page behind. The probe mirrors the settings that affect layout - format,
        // orientation, unit, the selected font - and nothing else.
        $probe = new self($this->defaultOrientation, $this->unit, $this->defaultFormat, $this->extraAllowedPaths);
        $probe->addPage();
        $probe->setFont($this->currentFont['family'], $this->currentFont['style'], $this->currentFont['size']);

        $top = 0.0;
        $probe->getHTMLCell($html, 0, $top, $width, 0);
        // documented upstream as TBBox, but its Text class does not import that alias
        /** @var TBBox $box */
        $box = $probe->getLastBBox();

        return max(0.0, ($box['y'] + $box['h']) - $top);
    }

    // endregion

    // region header & footer

    /**
     * Register a closure rendering the page header.
     *
     * The closure is bound to this instance and invoked for every page. It may draw directly
     * (`$this->addTextCell(...)`) and/or return a PDF content string, which is appended to the
     * page.
     */
    public function registerHeader(Closure $closure): void
    {
        $this->header_closure = $closure;
        $this->enableDefaultPageContent();
    }

    /**
     * Register a closure rendering the page footer. See {@see registerHeader()}.
     */
    public function registerFooter(Closure $closure): void
    {
        $this->footer_closure = $closure;
        $this->enableDefaultPageContent();
    }

    /**
     * Renders the registered header and footer closures onto every page.
     *
     * @return string PDF content
     */
    #[Override]
    public function defaultPageContent(int $pid = -1): string
    {
        $content = '';

        foreach ([$this->header_closure, $this->footer_closure] as $closure) {
            if (!$closure instanceof Closure) {
                continue;
            }

            // A static closure cannot be bound - Closure::call() would fail on it. Coding
            // standards mark every closure that does not mention $this as static
            // (php-cs-fixer's static_lambda rule does), so such closures do reach us; they
            // simply do not need the binding.
            $result = (new ReflectionFunction($closure))->isStatic()
                ? $closure($pid)
                : $closure->call($this, $pid);

            if (\is_string($result)) {
                $content .= $result;
            }
        }

        return $content;
    }

    // endregion

    /* create 'paper' methods */

    /**
     * @throws InvalidArgumentException if $orientation is not "P" or "L"
     */
    public static function createA3(string $orientation = 'P'): self
    {
        return new self($orientation, 'mm', 'A3');
    }

    /**
     * @throws InvalidArgumentException if $orientation is not "P" or "L"
     */
    public static function createA4(string $orientation = 'P'): self
    {
        return new self($orientation, 'mm', 'A4');
    }

    /**
     * @throws InvalidArgumentException if $orientation is not "P" or "L"
     */
    public static function createA5(string $orientation = 'P'): self
    {
        return new self($orientation, 'mm', 'A5');
    }

    /**
     * @throws InvalidArgumentException if $orientation is not "P" or "L"
     */
    public static function createA6(string $orientation = 'P'): self
    {
        return new self($orientation, 'mm', 'A6');
    }

    /* access to pdf-helper methods */

    public function addDefaultFonts(): void
    {
        PDFHelper::addDefaultFonts($this);
    }

    /**
     * @param array{pp: string, sender: string}|null $pp
     */
    public function addAddressBoxC5(string $address, ?array $pp = null, bool $debug = false): void
    {
        PDFHelper::addAddressBoxC5($this, $address, $pp, $debug);
    }

    public function addAddressBoxC5Left4Pingen(string $address, bool $debug = false): void
    {
        // Adressbereich (X/Y/W/H) 22/60/85.5/25.5mm
        PDFHelper::addAddressBoxC5Left4Pingen($this, $address, $debug);
    }

    /**
     * @param array{pp: string, sender: string}|null $pp
     */
    public function addAddressBoxC5Right(string $address, ?array $pp = null, bool $debug = false): void
    {
        PDFHelper::addAddressBoxC5Right($this, $address, $pp, $debug);
    }

    public function addAddressBoxC5Right4Pingen(string $address, bool $debug = false): void
    {
        // Adressbereich (X/Y/W/H) 118/60/85.5/25.5mm
        PDFHelper::addAddressBoxC5Right4Pingen($this, $address, $debug);
    }

    /**
     * @param array{pp: string, sender: string}|null $pp
     */
    public function addAddressBoxC65(string $address, ?array $pp = null, bool $debug = false): void
    {
        PDFHelper::addAddressBoxC65($this, $address, $pp, $debug);
    }

    /**
     * @param AddressType|string $mode       the address type: "S" ("K" is rejected by the standard)
     * @param Mode|null          $qrBillMode {@see Mode::STRICT}, or null for {@see getQrBillMode()}
     *
     * @throws InvalidQrBillException     if the bill breaks a rule of the QR-bill standard
     * @throws InvalidArgumentException   if $mode is not "S" or "K", $qrBillMode is lenient, the page
     *                                    is narrower than the bill or an asset is missing or cannot be drawn
     * @throws SwissQrBillInvalidArgument if the amount is out of range
     */
    public function addQrCodeEsrFooter(
        AddressType|string $mode,
        string $recipientName,
        ?string $recipientAddress1,
        ?string $recipientAddress2,
        ?string $recipientStreet,
        ?string $recipientBuildingNumber,
        ?string $recipientPostalCode,
        ?string $recipientCity,
        string $recipientCountryCode,
        string $senderName,
        ?string $senderAddress1,
        ?string $senderAddress2,
        ?string $senderStreet,
        ?string $senderBuildingNumber,
        ?string $senderPostalCode,
        ?string $senderCity,
        string $senderCountryCode,
        string $qr_iban,
        string $iban,
        ?int $amount,
        ?string $reference,
        ?string $subject,
        ?string $asset_schere = null,
        ?string $asset_kreuz = null,
        bool $use_optional_page_break = true,
        ?Mode $qrBillMode = null,
    ): void {
        // the whole bill is built and checked first, so a rejected one leaves the document
        // as it was - no page break, nothing drawn
        $prepared = PDFHelper::prepareQrCodeEsr(
            $mode,
            $recipientName,
            $recipientAddress1,
            $recipientAddress2,
            $recipientStreet,
            $recipientBuildingNumber,
            $recipientPostalCode,
            $recipientCity,
            $recipientCountryCode,
            $senderName,
            $senderAddress1,
            $senderAddress2,
            $senderStreet,
            $senderBuildingNumber,
            $senderPostalCode,
            $senderCity,
            $senderCountryCode,
            $qr_iban,
            $iban,
            $amount,
            $reference,
            $subject,
            $asset_schere,
            $asset_kreuz,
            $qrBillMode ?? $this->qrBillMode,
        );
        PDFHelper::checkAssets($this, $prepared);
        $newPage = $use_optional_page_break && $this->esrBillNeedsNewPage();
        $this->assertEsrBillFits($newPage);

        if ($newPage) {
            $this->addPage();
        }

        EsrBillRenderer::render($this, ...$prepared);
    }

    /**
     * @param AddressType|string $mode       the address type: "S" ("K" is rejected by the standard)
     * @param Mode|null          $qrBillMode {@see Mode::STRICT}, or null for {@see getQrBillMode()}
     *
     * @throws InvalidQrBillException     if the bill breaks a rule of the QR-bill standard
     * @throws InvalidArgumentException   if $mode is not "S" or "K", $qrBillMode is lenient, the page
     *                                    is narrower than the bill or an asset is missing or cannot be drawn
     * @throws SwissQrBillInvalidArgument if the amount is out of range
     */
    public function addQrCodeEsrPage(
        AddressType|string $mode,
        string $recipientName,
        ?string $recipientAddress1,
        ?string $recipientAddress2,
        ?string $recipientStreet,
        ?string $recipientBuildingNumber,
        ?string $recipientPostalCode,
        ?string $recipientCity,
        string $recipientCountryCode,
        string $senderName,
        ?string $senderAddress1,
        ?string $senderAddress2,
        ?string $senderStreet,
        ?string $senderBuildingNumber,
        ?string $senderPostalCode,
        ?string $senderCity,
        string $senderCountryCode,
        string $qr_iban,
        string $iban,
        ?int $amount,
        ?string $reference,
        ?string $subject,
        ?string $asset_schere = null,
        ?string $asset_kreuz = null,
        ?Mode $qrBillMode = null,
    ): void {
        // the whole bill is built and checked first, so a rejected one starts no page
        $prepared = PDFHelper::prepareQrCodeEsr(
            $mode,
            $recipientName,
            $recipientAddress1,
            $recipientAddress2,
            $recipientStreet,
            $recipientBuildingNumber,
            $recipientPostalCode,
            $recipientCity,
            $recipientCountryCode,
            $senderName,
            $senderAddress1,
            $senderAddress2,
            $senderStreet,
            $senderBuildingNumber,
            $senderPostalCode,
            $senderCity,
            $senderCountryCode,
            $qr_iban,
            $iban,
            $amount,
            $reference,
            $subject,
            $asset_schere,
            $asset_kreuz,
            $qrBillMode ?? $this->qrBillMode,
        );
        PDFHelper::checkAssets($this, $prepared);
        $this->assertEsrBillFits(true);

        $this->addPage();

        EsrBillRenderer::render($this, ...$prepared);
    }

    /**
     * Typed, DTO-based variant of {@see addQrCodeEsrFooter()}.
     *
     * Goes straight to `PDFHelper::addEsrPayment()`, which is the DTO rendering path -
     * the value objects are not unpacked into positional arguments on the way.
     *
     * @param Mode|null $qrBillMode {@see Mode::STRICT}, or null for {@see getQrBillMode()}
     *
     * @throws InvalidQrBillException     if the bill breaks a rule of the QR-bill standard
     * @throws InvalidArgumentException   if $qrBillMode is lenient, the page is narrower than the bill
     *                                    or an asset is missing or cannot be drawn
     * @throws SwissQrBillInvalidArgument if the amount is out of range: {@see EsrPayment} checks it
     *                                    when built, but its properties stay writable
     */
    public function addEsrPaymentFooter(EsrPayment $payment, Address $recipient, Address $sender, bool $use_optional_page_break = true, ?Mode $qrBillMode = null): void
    {
        // built and checked first, so a rejected bill leaves the document as it was
        $prepared = PDFHelper::prepareEsrPayment($payment, $recipient, $sender, $qrBillMode ?? $this->qrBillMode);
        PDFHelper::checkAssets($this, $prepared);
        $newPage = $use_optional_page_break && $this->esrBillNeedsNewPage();
        $this->assertEsrBillFits($newPage);

        if ($newPage) {
            $this->addPage();
        }

        EsrBillRenderer::render($this, ...$prepared);
    }

    /**
     * Typed, DTO-based variant of {@see addQrCodeEsrPage()}.
     *
     * @param Mode|null $qrBillMode {@see Mode::STRICT}, or null for {@see getQrBillMode()}
     *
     * @throws InvalidQrBillException     if the bill breaks a rule of the QR-bill standard
     * @throws InvalidArgumentException   if $qrBillMode is lenient, the page is narrower than the bill
     *                                    or an asset is missing or cannot be drawn
     * @throws SwissQrBillInvalidArgument if the amount is out of range: {@see EsrPayment} checks it
     *                                    when built, but its properties stay writable
     */
    public function addEsrPaymentPage(EsrPayment $payment, Address $recipient, Address $sender, ?Mode $qrBillMode = null): void
    {
        // built and checked first, so a rejected bill starts no page
        $prepared = PDFHelper::prepareEsrPayment($payment, $recipient, $sender, $qrBillMode ?? $this->qrBillMode);
        PDFHelper::checkAssets($this, $prepared);
        $this->assertEsrBillFits(true);

        $this->addPage();

        EsrBillRenderer::render($this, ...$prepared);
    }

    /**
     * Whether the QR-bill needs a new page because the current one is too low for it: it
     * occupies the bottom 105 mm, plus a little clearance.
     */
    private function esrBillNeedsNewPage(): bool
    {
        return $this->getPageHeight() < EsrLayout::PART_HEIGHT + 5;
    }

    /**
     * Checked before a page is started or anything is drawn, so a rejected bill leaves the
     * document as it was.
     *
     * @param bool $onNewPage whether the bill goes on a new page, which takes the format and
     *                        orientation given to the constructor
     *
     * @throws InvalidArgumentException if that page is narrower than the bill
     */
    private function assertEsrBillFits(bool $onNewPage): void
    {
        if ($onNewPage) {
            [$width, $height] = self::FORMATS[$this->defaultFormat];
            EsrBillRenderer::assertPageWidth('L' === $this->defaultOrientation ? $height : $width);

            return;
        }

        EsrBillRenderer::assertPageWidth($this->getPageWidth());
    }
}
